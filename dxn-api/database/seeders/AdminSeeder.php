<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    /** Stores a one-way fingerprint of the last ADMIN_PASSWORD this seeder applied. */
    private const MARKER_KEY = 'admin_bootstrap_secret_hash';

    /**
     * Creates or updates the admin from ADMIN_EMAIL / ADMIN_PASSWORD.
     * Values pasted into a host's variables UI often carry spaces, quotes or template
     * placeholders; clean them here and skip (with a log line) instead of creating an
     * account nobody can sign in to. Never fails the container boot.
     */
    public function run(): void
    {
        $email = strtolower(self::clean(config('app.admin_email')));
        $password = self::clean(config('app.admin_password'));

        $problem = match (true) {
            ! filter_var($email, FILTER_VALIDATE_EMAIL) => 'ADMIN_EMAIL is not a valid email',
            strlen($password) < 8 || str_contains($password, '<') => 'ADMIN_PASSWORD is missing, shorter than 8 characters or a template placeholder',
            default => null,
        };
        if ($problem) {
            $this->log("[bootstrap] admin not changed: {$problem}");

            return;
        }

        $secretHash = hash('sha256', $password);
        $existing = User::where('email', $email)->first();

        // Apply ADMIN_PASSWORD only when it is new. A password changed from the admin UI
        // survives restarts while ADMIN_PASSWORD stays unchanged (and should be removed).
        if ($existing && Setting::get(self::MARKER_KEY) === $secretHash) {
            // Backfill admins seeded before tenant assignment existed (their
            // tenant-scoped API calls would otherwise 403 forever).
            if ($existing->tenant_id === null && Tenant::defaultId() > 0) {
                $existing->forceFill(['tenant_id' => Tenant::defaultId()])->save();
            }
            $this->log('[bootstrap] admin '.self::mask($email).': unchanged (ADMIN_PASSWORD already applied)');

            return;
        }

        $user = User::unguarded(fn () => User::updateOrCreate(
            ['email' => $email],
            [
                'name' => 'Admin',
                'role' => 'admin',
                'password' => $password,
                'tenant_id' => Tenant::defaultId() ?: null,
                'is_active' => true,
            ],
        ));

        Setting::put(self::MARKER_KEY, $secretHash);

        $this->log('[bootstrap] admin '.self::mask($email).': '.($user->wasRecentlyCreated ? 'created' : 'password reset from ADMIN_PASSWORD'));
    }

    /** Trim whitespace and one pair of surrounding quotes. */
    public static function clean(mixed $value): string
    {
        $value = trim((string) $value);
        if (strlen($value) >= 2 && in_array($value[0], ['"', "'"], true) && $value[-1] === $value[0]) {
            $value = trim(substr($value, 1, -1));
        }

        return $value;
    }

    private static function mask(string $email): string
    {
        [$name, $domain] = explode('@', $email, 2);

        return substr($name, 0, 1).'***@'.$domain;
    }

    private function log(string $line): void
    {
        // Seeder output reaches the host's runtime logs; tests run without a console command.
        if ($this->command) {
            $this->command->getOutput()->writeln($line);
        }
    }
}
