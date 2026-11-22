<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Persistence;

use Filmoteka\Domain\User\User;
use Filmoteka\Domain\User\UserRepositoryInterface;

final class PdoUserRepository implements UserRepositoryInterface
{
    public function __construct(private readonly Database $db)
    {
    }

    public function findById(int $id): ?User
    {
        $row = $this->db->selectOne('SELECT * FROM users WHERE id = :id', ['id' => $id]);

        return $row === null ? null : $this->hydrate($row);
    }

    public function findByEmail(string $email): ?User
    {
        $row = $this->db->selectOne('SELECT * FROM users WHERE email = :email', ['email' => mb_strtolower($email)]);

        return $row === null ? null : $this->hydrate($row);
    }

    public function findByUsername(string $username): ?User
    {
        $row = $this->db->selectOne('SELECT * FROM users WHERE username = :username', ['username' => $username]);

        return $row === null ? null : $this->hydrate($row);
    }

    public function emailExists(string $email): bool
    {
        return (int) $this->db->scalar('SELECT COUNT(*) FROM users WHERE email = :email', ['email' => mb_strtolower($email)]) > 0;
    }

    public function usernameExists(string $username): bool
    {
        return (int) $this->db->scalar('SELECT COUNT(*) FROM users WHERE username = :username', ['username' => $username]) > 0;
    }

    public function create(string $email, string $username, string $passwordHash, string $role = User::ROLE_USER): User
    {
        $id = $this->db->insert(
            'INSERT INTO users (email, username, password_hash, role, created_at, updated_at)
             VALUES (:email, :username, :hash, :role, NOW(), NOW())',
            [
                'email'    => mb_strtolower($email),
                'username' => $username,
                'hash'     => $passwordHash,
                'role'     => $role,
            ]
        );

        $user = $this->findById($id);
        if ($user === null) {
            throw new \RuntimeException('Не удалось создать пользователя');
        }

        return $user;
    }

    public function updateProfile(int $id, ?string $displayName, ?string $bio): void
    {
        $this->db->execute(
            'UPDATE users SET display_name = :display_name, bio = :bio, updated_at = NOW() WHERE id = :id',
            ['id' => $id, 'display_name' => $displayName, 'bio' => $bio]
        );
    }

    public function updatePasswordHash(int $id, string $passwordHash): void
    {
        $this->db->execute(
            'UPDATE users SET password_hash = :hash, updated_at = NOW() WHERE id = :id',
            ['id' => $id, 'hash' => $passwordHash]
        );
    }

    public function updateRole(int $id, string $role): void
    {
        $this->db->execute('UPDATE users SET role = :role, updated_at = NOW() WHERE id = :id', ['id' => $id, 'role' => $role]);
    }

    public function findCredentialsByEmail(string $email): ?array
    {
        $row = $this->db->selectOne(
            'SELECT id, email, password_hash, is_active FROM users WHERE email = :email',
            ['email' => mb_strtolower($email)]
        );

        return $row ?? null;
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): User
    {
        return new User(
            id: (int) $row['id'],
            email: (string) $row['email'],
            username: (string) $row['username'],
            passwordHash: (string) $row['password_hash'],
            role: (string) $row['role'],
            displayName: $row['display_name'] !== null ? (string) $row['display_name'] : null,
            avatarPath: $row['avatar_path'] !== null ? (string) $row['avatar_path'] : null,
            bio: $row['bio'] !== null ? (string) $row['bio'] : null,
            isActive: (bool) $row['is_active'],
            createdAt: (string) $row['created_at'],
        );
    }
}
