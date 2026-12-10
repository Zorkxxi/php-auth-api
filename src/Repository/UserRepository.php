<?php

declare(strict_types=1);

namespace App\Repository;

use App\Database\Database;
use PDOException;

final class UserRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function create(string $name, string $email, string $passwordHash): array
    {
        $now = time();

        try {
            $this->database->execute(
                'INSERT INTO users (name, email, password_hash, session_version, created_at, updated_at)
                 VALUES (:name, :email, :password_hash, 1, :created_at, :updated_at)',
                [
                    'name' => $name,
                    'email' => $email,
                    'password_hash' => $passwordHash,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        } catch (PDOException $exception) {
            if ($this->isDuplicateKey($exception)) {
                throw new DuplicateEmailException('Email already exists.', 0, $exception);
            }

            throw $exception;
        }

        $user = $this->findById((int) $this->database->lastInsertId());

        if ($user === null) {
            throw new PDOException('Failed to load created user.');
        }

        return $user;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByEmail(string $email): ?array
    {
        return $this->database->fetch(
            'SELECT id, name, email, password_hash, session_version, created_at, updated_at
             FROM users WHERE email = :email LIMIT 1',
            ['email' => $email]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->database->fetch(
            'SELECT id, name, email, password_hash, session_version, created_at, updated_at
             FROM users WHERE id = :id LIMIT 1',
            ['id' => $id]
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function updateProfile(int $id, string $name, string $email): array
    {
        try {
            $this->database->execute(
                'UPDATE users SET name = :name, email = :email, updated_at = :updated_at WHERE id = :id',
                [
                    'name' => $name,
                    'email' => $email,
                    'updated_at' => time(),
                    'id' => $id,
                ]
            );
        } catch (PDOException $exception) {
            if ($this->isDuplicateKey($exception)) {
                throw new DuplicateEmailException('Email already exists.', 0, $exception);
            }

            throw $exception;
        }

        $user = $this->findById($id);

        if ($user === null) {
            throw new PDOException('Failed to load updated user.');
        }

        return $user;
    }

    public function updatePasswordHash(int $id, string $passwordHash): void
    {
        $this->database->execute(
            'UPDATE users SET password_hash = :password_hash, updated_at = :updated_at WHERE id = :id',
            [
                'password_hash' => $passwordHash,
                'updated_at' => time(),
                'id' => $id,
            ]
        );
    }

    public function updatePasswordAndSessionVersion(int $id, string $passwordHash, int $sessionVersion): void
    {
        $this->database->execute(
            'UPDATE users
             SET password_hash = :password_hash, session_version = :session_version, updated_at = :updated_at
             WHERE id = :id',
            [
                'password_hash' => $passwordHash,
                'session_version' => $sessionVersion,
                'updated_at' => time(),
                'id' => $id,
            ]
        );
    }

    private function isDuplicateKey(PDOException $exception): bool
    {
        $driverCode = $exception->errorInfo[1] ?? null;

        return $exception->getCode() === '23000' && in_array($driverCode, [1062, 2067, 19], true);
    }
}
