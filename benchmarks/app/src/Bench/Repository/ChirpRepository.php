<?php

declare(strict_types=1);

namespace Bench\Repository;

use PhpDb\Adapter\AdapterInterface;
use PhpDb\Adapter\Driver\StatementInterface;

use function is_array;
use function is_iterable;
use function is_object;

/**
 * The two queries the benchmark app makes: a page of chirps with its author, and one chirp.
 *
 * Parameterised strings rather than Sql objects, because the benchmark is about the cost of the
 * request and not about the query builder.
 */
final readonly class ChirpRepository
{
    private const string ROW = <<<'SQL'
        SELECT c.id, c.text, c.author_id, a.username
        FROM chirps c
        JOIN authors a ON a.id = c.author_id
        SQL;

    public function __construct(
        private AdapterInterface $adapter,
    ) {}

    public function count(): int
    {
        $rows = $this->rows(sql: 'SELECT COUNT(*) AS total FROM chirps');

        return (int) ($rows[0]['total'] ?? 0);
    }

    /** @return list<array{id: int, text: string, author_id: int, author: array{id: int, username: string}}> */
    public function page(int $limit, int $offset): array
    {
        return $this->map($this->rows(
            sql       : self::ROW . ' ORDER BY c.id DESC LIMIT ? OFFSET ?',
            parameters: [$limit, $offset],
        ));
    }

    /** @return array{id: int, text: string, author_id: int, author: array{id: int, username: string}}|null */
    public function find(int $id): ?array
    {
        return $this->map($this->rows(
            sql       : self::ROW . ' WHERE c.id = ?',
            parameters: [$id],
        ))[0] ?? null;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array{id: int, text: string, author_id: int, author: array{id: int, username: string}}>
     */
    private function map(array $rows): array
    {
        $chirps = [];

        foreach ($rows as $row) {
            $chirps[] = [
                'id'        => (int) $row['id'],
                'text'      => (string) $row['text'],
                'author_id' => (int) $row['author_id'],
                'author'    => [
                    'id'       => (int) $row['author_id'],
                    'username' => (string) $row['username'],
                ],
            ];
        }

        return $chirps;
    }

    /**
     * @param list<int> $parameters
     *
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql, array $parameters = []): array
    {
        $result = $this->adapter->query($sql, $parameters);

        // Without parameters PhpDb hands back the statement unexecuted, and executing it yields the
        // driver's result rather than a result set. Both are iterable, so normalise here.
        if ($result instanceof StatementInterface) {
            $result = $result->execute();
        }

        if (! is_iterable($result)) {
            return [];
        }

        $rows = [];

        foreach ($result as $row) {
            // The driver yields stdClass rows unless a fetch mode says otherwise.
            if (is_object($row)) {
                $row = (array) $row;
            }

            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}