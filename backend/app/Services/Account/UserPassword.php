<?php

namespace App\Services\Account;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserPassword
{
    public static function rules(): array
    {
        return ['bail', 'required', 'string', 'max:128', 'confirmed', 'regex:/[\p{S}\p{P}]/u', Password::min(8)->mixedCase()->numbers()->symbols()];
    }

    public function hash(#[\SensitiveParameter] string $password): string
    {
        return Hash::driver('argon2id')->make($password);
    }

    public function matches(#[\SensitiveParameter] string $password, #[\SensitiveParameter] ?string $hash): bool
    {
        if (! $hash) {
            return false;
        }
        $algorithm = password_get_info($hash)['algoName'];
        // Legacy bcrypt cannot distinguish suffixes beyond its 72-byte boundary.
        if ($algorithm === 'bcrypt' && strlen($password) > 72) {
            return false;
        }

        return in_array($algorithm, ['bcrypt', 'argon2id'], true) && password_verify($password, $hash);
    }

    public function ensureNotCompromised(#[\SensitiveParameter] string $password): void
    {
        $hash = strtoupper(sha1($password));
        try {
            $client = Http::timeout(5)->connectTimeout(3)->withHeaders(['Add-Padding' => 'true']);
            // On Windows, use the OS trust store when supported by libcurl.
            // Keep peer and hostname verification enabled; a stale PEM must not
            // force developers to disable TLS verification for the breach check.
            if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
                $client = $client->withOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]]);
            }
            $response = $client->get('https://api.pwnedpasswords.com/range/'.substr($hash, 0, 5));
        } catch (ConnectionException) {
            abort(503, 'Password safety check is temporarily unavailable.');
        }
        abort_unless($response->successful(), 503);
        $lines = preg_split('/\r?\n/', trim($response->body()));
        abort_unless($lines && collect($lines)->every(fn ($line) => preg_match('/^[A-F0-9]{35}:\d+$/iD', $line)), 503);
        foreach ($lines as $line) {
            [$suffix, $count] = explode(':', $line);
            if (hash_equals(substr($hash, 5), strtoupper($suffix)) && (int) $count > 0) {
                throw ValidationException::withMessages(['password' => 'Choose a password that has not appeared in a known data breach.']);
            }
        }
    }
}
