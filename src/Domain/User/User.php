<?php

declare(strict_types=1);

namespace Filmoteka\Domain\User;

final readonly class User
{
    public const ROLE_GUEST   = 'guest';
    public const ROLE_USER    = 'user';
    public const ROLE_MODERATOR = 'moderator';
    public const ROLE_ADMIN   = 'admin';

    public const ROLES = [self::ROLE_USER, self::ROLE_MODERATOR, self::ROLE_ADMIN];

    private const ROLE_WEIGHT = [
        self::ROLE_GUEST     => 0,
        self::ROLE_USER      => 1,
        self::ROLE_MODERATOR => 2,
        self::ROLE_ADMIN     => 3,
    ];

    /**
     * @param array<int, string> $permissions Дополнительные права, вычисленные политикой
     */
    public function __construct(
        public int $id,
        public string $email,
        public string $username,
        public string $passwordHash,
        public string $role,
        public ?string $displayName = null,
        public ?string $avatarPath = null,
        public ?string $bio = null,
        public bool $isActive = true,
        public ?string $createdAt = null,
    ) {
    }

    public function name(): string
    {
        return $this->displayName !== null && $this->displayName !== '' ? $this->displayName : $this->username;
    }

    public function hasRole(string $role): bool
    {
        return $this->role === $role;
    }

    /**
     * Проверка «не ниже» указанной роли (иерархия, а не перечисление).
     */
    public function hasRoleAtLeast(string $role): bool
    {
        return (self::ROLE_WEIGHT[$this->role] ?? -1) >= (self::ROLE_WEIGHT[$role] ?? PHP_INT_MAX);
    }

    public function isStaff(): bool
    {
        return $this->hasRoleAtLeast(self::ROLE_MODERATOR);
    }

    /**
     * Публичное представление: хеш пароля и служебные поля не попадают в вывод.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'           => $this->id,
            'email'        => $this->email,
            'username'     => $this->username,
            'display_name' => $this->name(),
            'role'         => $this->role,
            'avatar_path'  => $this->avatarPath,
            'bio'          => $this->bio,
            'created_at'   => $this->createdAt,
        ];
    }
}
