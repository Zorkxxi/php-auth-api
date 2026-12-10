<?php

declare(strict_types=1);

namespace App\Service;

use App\Http\ApiException;
use App\Repository\DuplicateEmailException;
use App\Repository\UserRepository;

final class AuthService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly SessionManager $sessions,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function register(string $name, string $email, string $password): array
    {
        $hash = password_hash($password, PASSWORD_DEFAULT);

        try {
            return $this->users->create($name, $email, $hash);
        } catch (DuplicateEmailException) {
            throw ApiException::conflict('email_taken', 'Пользователь с таким email уже существует.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function login(string $email, string $password): array
    {
        $user = $this->users->findByEmail($email);

        if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
            throw ApiException::unauthorized('invalid_credentials', 'Неверный email или пароль.');
        }

        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $this->users->updatePasswordHash((int) $user['id'], password_hash($password, PASSWORD_DEFAULT));
        }

        $this->sessions->regenerate();
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['session_version'] = (int) $user['session_version'];

        return $user;
    }

    public function logout(): void
    {
        $this->sessions->destroy();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function currentUser(): ?array
    {
        $this->sessions->start();
        $userId = $_SESSION['user_id'] ?? null;
        $sessionVersion = $_SESSION['session_version'] ?? null;

        if (!is_int($userId) || !is_int($sessionVersion)) {
            return null;
        }

        $user = $this->users->findById($userId);

        if ($user === null || (int) $user['session_version'] !== $sessionVersion) {
            unset($_SESSION['user_id'], $_SESSION['session_version']);
            return null;
        }

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    public function requireUser(): array
    {
        $user = $this->currentUser();

        if ($user === null) {
            throw ApiException::unauthorized('authentication_required', 'Требуется аутентификация.');
        }

        return $user;
    }

    /**
     * @param array{name?: string, email?: string} $updates
     * @return array<string, mixed>
     */
    public function updateProfile(array $user, array $updates): array
    {
        $name = $updates['name'] ?? (string) $user['name'];
        $email = $updates['email'] ?? (string) $user['email'];

        try {
            return $this->users->updateProfile((int) $user['id'], $name, $email);
        } catch (DuplicateEmailException) {
            throw ApiException::conflict('email_taken', 'Пользователь с таким email уже существует.');
        }
    }

    /**
     * @param array<string, mixed> $user
     */
    public function changePassword(array $user, string $currentPassword, string $newPassword): void
    {
        if (!password_verify($currentPassword, (string) $user['password_hash'])) {
            throw ApiException::validationFailed([
                'current_password' => 'Текущий пароль указан неверно.',
            ]);
        }

        $newVersion = (int) $user['session_version'] + 1;
        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

        $this->users->updatePasswordAndSessionVersion((int) $user['id'], $newHash, $newVersion);

        $this->sessions->regenerate();
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['session_version'] = $newVersion;
    }

    /**
     * @param array<string, mixed> $user
     * @return array{id: int, name: string, email: string, created_at: int, updated_at: int}
     */
    public function publicUser(array $user): array
    {
        return [
            'id' => (int) $user['id'],
            'name' => (string) $user['name'],
            'email' => (string) $user['email'],
            'created_at' => (int) $user['created_at'],
            'updated_at' => (int) $user['updated_at'],
        ];
    }
}
