<?php

declare(strict_types=1);

namespace App\Support;

use App\Http\ApiException;

final class Validator
{
    private const PASSWORD_MAX_BYTES = 72;

    /**
     * @param array<string, mixed> $data
     * @return array{name: string, email: string, password: string}
     */
    public static function registration(array $data): array
    {
        $errors = [];
        $name = self::stringValue($data, 'name', $errors);
        $email = self::stringValue($data, 'email', $errors);
        $password = self::stringValue($data, 'password', $errors);
        $confirmation = self::stringValue($data, 'password_confirmation', $errors);

        if ($name !== null) {
            $nameError = self::nameError($name);

            if ($nameError !== null) {
                $errors['name'] = $nameError;
            } else {
                $name = trim($name);
            }
        }

        if ($email !== null) {
            $email = self::lower(trim($email));

            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || self::length($email) > 190) {
                $errors['email'] = 'Укажите корректный email.';
            }
        }

        if ($password !== null) {
            $passwordError = self::passwordError($password);

            if ($passwordError !== null) {
                $errors['password'] = $passwordError;
            }
        }

        if ($password !== null && $confirmation !== null && $password !== $confirmation) {
            $errors['password_confirmation'] = 'Подтверждение пароля не совпадает.';
        }

        if ($errors !== []) {
            throw ApiException::validationFailed($errors);
        }

        return [
            'name' => (string) $name,
            'email' => (string) $email,
            'password' => (string) $password,
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{email: string, password: string}
     */
    public static function login(array $data): array
    {
        $errors = [];
        $email = self::stringValue($data, 'email', $errors);
        $password = self::stringValue($data, 'password', $errors);

        if ($email !== null) {
            $email = self::lower(trim($email));

            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || self::length($email) > 190) {
                $errors['email'] = 'Укажите корректный email.';
            }
        }

        if ($errors !== []) {
            throw ApiException::validationFailed($errors);
        }

        return [
            'email' => (string) $email,
            'password' => (string) $password,
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{name?: string, email?: string}
     */
    public static function profileUpdate(array $data): array
    {
        $errors = [];
        $result = [];

        if (array_key_exists('name', $data)) {
            if (!is_string($data['name'])) {
                $errors['name'] = 'Имя должно быть строкой.';
            } else {
                $nameError = self::nameError($data['name']);

                if ($nameError !== null) {
                    $errors['name'] = $nameError;
                } else {
                    $result['name'] = trim($data['name']);
                }
            }
        }

        if (array_key_exists('email', $data)) {
            if (!is_string($data['email'])) {
                $errors['email'] = 'Email должен быть строкой.';
            } else {
                $email = self::lower(trim($data['email']));

                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || self::length($email) > 190) {
                    $errors['email'] = 'Укажите корректный email.';
                } else {
                    $result['email'] = $email;
                }
            }
        }

        if ($errors !== []) {
            throw ApiException::validationFailed($errors);
        }

        if ($result === []) {
            throw ApiException::validationFailed([
                'profile' => 'Передайте хотя бы одно разрешённое поле: name или email.',
            ]);
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $data
     * @return array{current_password: string, password: string}
     */
    public static function passwordChange(array $data): array
    {
        $errors = [];
        $currentPassword = self::stringValue($data, 'current_password', $errors);
        $password = self::stringValue($data, 'password', $errors);
        $confirmation = self::stringValue($data, 'password_confirmation', $errors);

        if ($password !== null) {
            $passwordError = self::passwordError($password);

            if ($passwordError !== null) {
                $errors['password'] = $passwordError;
            }
        }

        if ($password !== null && $confirmation !== null && $password !== $confirmation) {
            $errors['password_confirmation'] = 'Подтверждение пароля не совпадает.';
        }

        if ($errors !== []) {
            throw ApiException::validationFailed($errors);
        }

        return [
            'current_password' => (string) $currentPassword,
            'password' => (string) $password,
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $errors
     */
    private static function stringValue(array $data, string $field, array &$errors): ?string
    {
        if (!array_key_exists($field, $data) || !is_string($data[$field]) || trim($data[$field]) === '') {
            $errors[$field] = 'Поле обязательно для заполнения.';
            return null;
        }

        return $data[$field];
    }

    private static function nameError(string $name): ?string
    {
        if (preg_match('/\p{Cc}/u', $name) === 1) {
            return 'Имя не должно содержать управляющие символы.';
        }

        // Limit display names to characters commonly used in person names.
        // This is a data-quality rule; safe rendering still belongs to the output layer.
        if (preg_match('/^[\p{L}\p{N} \-\']+$/u', $name) !== 1) {
            return 'Имя может содержать только буквы, цифры, пробелы, дефисы и апострофы.';
        }

        $length = self::length(trim($name));

        if ($length < 2 || $length > 100) {
            return 'Имя должно содержать от 2 до 100 символов.';
        }

        return null;
    }

    private static function passwordError(string $password): ?string
    {
        if (self::length($password) < 8) {
            return 'Пароль должен содержать минимум 8 символов.';
        }

        // bcrypt silently truncates input at 72 bytes. Longer passwords add no entropy;
        // rejecting them removes ambiguity instead of silently accepting a shorter effective secret.
        if (strlen($password) > self::PASSWORD_MAX_BYTES) {
            return 'Пароль должен содержать не более 72 байт.';
        }

        if (preg_match('/\p{Lu}/u', $password) !== 1) {
            return 'Пароль должен содержать хотя бы одну заглавную букву.';
        }

        if (preg_match('/\p{Ll}/u', $password) !== 1) {
            return 'Пароль должен содержать хотя бы одну строчную букву.';
        }

        if (preg_match('/\p{Nd}/u', $password) !== 1) {
            return 'Пароль должен содержать хотя бы одну цифру.';
        }

        if (preg_match('/[\p{P}\p{S}]/u', $password) !== 1) {
            return 'Пароль должен содержать хотя бы один спецсимвол.';
        }

        return null;
    }

    private static function lower(string $value): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($value) : strtolower($value);
    }

    private static function length(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
    }
}
