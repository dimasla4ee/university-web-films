<?php

declare(strict_types=1);

namespace Filmoteka\Infrastructure\Security;

use Filmoteka\Application\Service\Validator;

/**
 * Политика паролей: длина, цифра, запрет очевидных значений.
 * Хеширование — только password_hash() с PASSWORD_DEFAULT (bcrypt/argon2id).
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 8;
    public const MAX_LENGTH = 128;

    private const WEAK = ['password', '12345678', 'qwerty123', 'admin123', 'letmein1', 'filmoteka', 'password123', 'password1'];

    public static function validate(string $password, int $minLength = self::MIN_LENGTH): Validator
    {
        $validator = new Validator(['password' => $password]);
        $validator->required('password', 'Пароль')
            ->stringLength('password', 'Пароль', $minLength, self::MAX_LENGTH)
            ->pattern('password', 'Пароль', '/\d/', 'должен содержать хотя бы одну цифру')
            ->custom('password', !in_array(mb_strtolower($password), self::WEAK, true), 'Пароль слишком простой');

        return $validator;
    }

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    public static function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }
}
