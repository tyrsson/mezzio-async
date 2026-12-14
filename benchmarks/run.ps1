#Requires -Version 5.1
<#
.SYNOPSIS
    Drives the benchmark: the database, the application under test, and the load generator.

.DESCRIPTION
    Everything runs through wslc on this host. The application container is pinned to one CPU and
    4 GiB, which is the instance size Laravel used for its own run. See README.md for what that
    does and does not make comparable.

.EXAMPLE
    ./run.ps1 seed
    ./run.ps1 up -Workers 4
    ./run.ps1 steady
    ./run.ps1 ramp -Workers 4
#>
[CmdletBinding()]
param(
    [Parameter(Position = 0)]
    [ValidateSet('seed', 'up', 'down', 'steady', 'ramp', 'status', 'analyse')]
    [string] $Action = 'status',

    [int] $Workers = 4,

    [string] $Duration = ''
)

$ErrorActionPreference = 'Stop'

$wslc    = 'C:\Program Files\WSL\wslc.exe'
$root    = $PSScriptRoot
$app     = Join-Path $root 'app'
$ini     = Join-Path $app 'php-prod.ini'
$results = Join-Path $root 'results'
$workspace = (Resolve-Path (Join-Path $root '..\..')).Path
$network = 'app-net'
$phpImage = 'trueasync/php-true-async:1.1.3-php8.6'

function Invoke-Wslc {
    param([Parameter(ValueFromRemainingArguments = $true)][string[]] $Arguments)

    & $wslc @Arguments
    if ($LASTEXITCODE -ne 0) {
        throw "wslc $($Arguments -join ' ') exited $LASTEXITCODE"
    }
}

function Start-Database {
    Invoke-Wslc @('rm', '-f', 'bench-mysql') | Out-Null
    Invoke-Wslc @(
        'run', '-d', '--name', 'bench-mysql', '--network', $network,
        '--cpus=2', '--memory=4g',
        '-e', 'MYSQL_ROOT_PASSWORD=bench', '-e', 'MYSQL_DATABASE=bench',
        '-e', 'MYSQL_USER=bench', '-e', 'MYSQL_PASSWORD=bench',
        'mysql:8.4'
    ) | Out-Null

    Write-Host 'waiting for MySQL'
    for ($attempt = 1; $attempt -le 60; $attempt++) {
        $probe = & $wslc exec bench-mysql mysqladmin ping -ubench -pbench --silent 2>&1
        if ($LASTEXITCODE -eq 0) { return }
        Start-Sleep -Seconds 2
    }

    throw 'MySQL did not become ready'
}

function Seed-Database {
    Get-Content (Join-Path $root 'seed.sql') -Raw |
        & $wslc exec -i bench-mysql mysql -ubench -pbench bench 2>&1 | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'seeding failed' }

    & $wslc exec bench-mysql mysql -ubench -pbench -N -e 'SELECT COUNT(*) FROM chirps' bench 2>&1 |
        Where-Object { $_ -match '^\d+$' } |
        ForEach-Object { Write-Host "seeded $_ chirps" }
}

function Start-App {
    Invoke-Wslc @('rm', '-f', 'bench-app') | Out-Null
    Invoke-Wslc @(
        'run', '-d', '--name', 'bench-app', '--network', $network,
        '--cpus=1', '--memory=4g', '-p', '127.0.0.1:8090:8090',
        '-e', 'BENCH_DB_HOST=bench-mysql', '-e', 'BENCH_DB_NAME=bench',
        '-e', 'BENCH_DB_USER=bench', '-e', 'BENCH_DB_PASSWORD=bench',
        '-v', "${workspace}:/workspace",
        '-v', "${ini}:/etc/php.d/zz-bench.ini:ro",
        '-w', '/workspace/webware-async/benchmarks/app',
        $phpImage,
        'php', 'vendor/bin/webware', 'async:start', "--workers=$Workers", '--port=8090'
    ) | Out-Null

    Write-Host "waiting for the app on 8090 with $Workers workers"
    for ($attempt = 1; $attempt -le 60; $attempt++) {
        try {
            $response = Invoke-WebRequest -Uri 'http://127.0.0.1:8090/api/v1/chirps' -UseBasicParsing -TimeoutSec 3
            if ($response.StatusCode -eq 200) { return }
        } catch {
            Start-Sleep -Seconds 1
        }
    }

    throw 'The application did not answer'
}

function Invoke-Load {
    param([ValidateSet('steady', 'ramp')][string] $Profile)

    $stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
    $name  = "${stamp}-${Profile}-w${Workers}"

    $arguments = @(
        'run', '--rm', '--network', $network, '--cpus=8', '--memory=8g',
        '-v', "${root}:/bench", '-w', '/bench', 'grafana/k6',
        'run', '--quiet', '--no-color',
        "--summary-export=/bench/results/${name}.json",
        "--out", "json=/bench/results/${name}.json.gz",
        '-e', 'BASE_URL=http://bench-app:8090',
        '-e', "PROFILE=${Profile}"
    )

    if ($Duration -ne '') { $arguments += @('-e', "DURATION=${Duration}") }
    $arguments += 'k6/benchmark.js'

    Write-Host "running the ${Profile} profile as ${name}"
    Invoke-Wslc $arguments

    node (Join-Path $root 'analyse.js') (Join-Path $results "${name}.json.gz")
}

switch ($Action) {
    'seed' {
        Start-Database
        Seed-Database
    }
    'up' { Start-App }
    'down' {
        & $wslc rm -f bench-app | Out-Null
        & $wslc rm -f bench-mysql | Out-Null
    }
    'status' {
        & $wslc ps | Select-String 'bench-'
    }
    'steady' { Invoke-Load -Profile steady }
    'ramp' { Invoke-Load -Profile ramp }
    'analyse' {
        Get-ChildItem $results -Filter '*.json.gz' |
            ForEach-Object { node (Join-Path $root 'analyse.js') $_.FullName }
    }
}
