<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Persistence;

use Filmoteka\Application\Exception\RepositoryException;
use Filmoteka\Infrastructure\Support\Config;
use PDO;
use PDOException;
use Throwable;

/**
 * Фабрика PDO-подключения и тонкая обёртка для запросов.
 *
 * Все запросы выполняются через подготовленные выражения (ATTR_EMULATE_PREPARES=false),
 * поэтому значения параметров не попадают в текст SQL.
 */
final class Database
{
    private ?PDO $pdo = null;

    /** @var array<string, int> счётчик выполненных запросов (для проверки N+1) */
    private array $queryLog = [];

    public function __construct(private readonly Config $config)
    {
    }

    public function pdo(): PDO
    {
        if ($this->pdo instanceof PDO) {
            return $this->pdo;
        }

        $dsn = sprintf(
            '%s:host=%s;port=%d;dbname=%s;charset=%s',
            $this->config->string('db.driver', 'mysql'),
            $this->config->string('db.host', '127.0.0.1'),
            $this->config->int('db.port', 3306),
            $this->config->string('db.database', 'filmoteka'),
            $this->config->string('db.charset', 'utf8mb4'),
        );

        try {
            $this->pdo = new PDO($dsn, $this->config->string('db.username'), $this->config->string('db.password'), [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
            ]);
        } catch (PDOException $e) {
            throw new RepositoryException('Не удалось подключиться к базе данных', $e);
        }

        return $this->pdo;
    }

    /**
     * @param array<string, mixed> $params
     */
    public function select(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>|null
     */
    public function selectOne(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $params
     */
    public function scalar(string $sql, array $params = []): mixed
    {
        $value = $this->run($sql, $params)->fetchColumn();

        return $value === false ? null : $value;
    }

    /**
     * @param array<string, mixed> $params
     */
    public function execute(string $sql, array $params = []): int
    {
        return $this->run($sql, $params)->rowCount();
    }

    public function insert(string $sql, array $params = []): int
    {
        $this->run($sql, $params);

        return (int) $this->pdo()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $params
     */
    private function run(string $sql, array $params): \PDOStatement
    {
        $this->queryLog[] = $sql;
        try {
            $statement = $this->pdo()->prepare($sql);
            foreach ($params as $name => $value) {
                $type = match (true) {
                    is_int($value)  => PDO::PARAM_INT,
                    is_bool($value) => PDO::PARAM_BOOL,
                    is_null($value) => PDO::PARAM_NULL,
                    default         => PDO::PARAM_STR,
                };
                $statement->bindValue(is_int($name) ? $name + 1 : $name, $value, $type);
            }
            $statement->execute();

            return $statement;
        } catch (PDOException $e) {
            // Наружу — доменное исключение без SQL и DSN.
            throw new RepositoryException('Ошибка выполнения запроса к базе данных', $e);
        }
    }

    public function beginTransaction(): void
    {
        $this->pdo()->beginTransaction();
    }

    public function commit(): void
    {
        if ($this->pdo()->inTransaction()) {
            $this->pdo()->commit();
        }
    }

    public function rollBack(): void
    {
        if ($this->pdo()->inTransaction()) {
            $this->pdo()->rollBack();
        }
    }

    /**
     * Единая точка выполнения транзакции с гарантированным откатом.
     *
     * @template T
     * @param callable(Database): T $callback
     * @return T
     */
    public function transactional(callable $callback): mixed
    {
        $this->beginTransaction();
        try {
            $result = $callback($this);
            $this->commit();

            return $result;
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    /** @return array<int, string> */
    public function queryLog(): array
    {
        return $this->queryLog;
    }

    public function resetQueryLog(): void
    {
        $this->queryLog = [];
    }

    public function queryCount(): int
    {
        return count($this->queryLog);
    }

    public function serverVersion(): string
    {
        return (string) $this->scalar('SELECT VERSION()');
    }
}
