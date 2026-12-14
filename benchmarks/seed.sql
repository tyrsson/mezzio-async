-- The dataset from Laravel's benchmark seeder: 10 authors and 200 chirps.
CREATE TABLE IF NOT EXISTS authors (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS chirps (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    text VARCHAR(255) NOT NULL,
    author_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY chirps_author_id_index (author_id),
    CONSTRAINT chirps_author_id_foreign FOREIGN KEY (author_id) REFERENCES authors (id)
) ENGINE = InnoDB;

INSERT INTO authors (id, username, created_at, updated_at)
SELECT n,
       CONCAT('author', n),
       '2026-01-01 00:00:00',
       '2026-01-01 00:00:00'
FROM (
    SELECT ones.n + tens.n * 10 + 1 AS n
    FROM (SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
          UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) AS ones
    CROSS JOIN (SELECT 0 AS n) AS tens
) AS numbers
WHERE n <= 10
ON DUPLICATE KEY UPDATE username = VALUES(username);

INSERT INTO chirps (id, text, author_id, created_at, updated_at)
SELECT n,
       CONCAT('Chirp ', n),
       ((n - 1) % 10) + 1,
       '2026-01-01 00:00:00',
       '2026-01-01 00:00:00'
FROM (
    SELECT ones.n + tens.n * 10 + hundreds.n * 100 + 1 AS n
    FROM (SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
          UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) AS ones
    CROSS JOIN (SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
          UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) AS tens
    CROSS JOIN (SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2) AS hundreds
) AS numbers
WHERE n <= 200
ON DUPLICATE KEY UPDATE text = VALUES(text), author_id = VALUES(author_id);