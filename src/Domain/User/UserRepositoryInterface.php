<?php

declare(strict_types=1);

namespace Filmoteka\Domain\User;

interface UserRepositoryInterface
{
    public function findById(int $id): ?User;

    public function findByEmail(string $email): ?User;

    public function findByUsername(string $username): ?User;

    public function emailExists(string $email): bool;

    public function usernameExists(string $username): bool;

    public function create(string $email, string $username, string $passwordHash, string $role = User::ROLE_USER): User;

    public function updateProfile(int $id, ?string $displayName, ?string $bio): void;

    public function updatePasswordHash(int $id, string $passwordHash): void;

    public function updateRole(int $id, string $role): void;

    /** @return array<string, mixed>|null запись для сверки пароля */
    public function findCredentialsByEmail(string $email): ?array;
}
