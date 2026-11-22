<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Persistence;

/**
 * Обёртка над транзакциями БД. Выделена отдельно, чтобы сервисы
 * не зависели от PDO и могли тестироваться с другими реализациями.
 */
final class TransactionManager
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @template T
     * @param callable(Database): T $callback
     * @return T
     */
    public function run(callable $callback): mixed
    {
        return $this->db->transactional(static fn (Database $db): mixed => $callback($db));
    }
}
