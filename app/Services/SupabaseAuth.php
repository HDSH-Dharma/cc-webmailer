<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class SupabaseAuth
{
    public function enabled(): bool
    {
        return filled(config('services.supabase.url')) && filled(config('services.supabase.service_role_key'));
    }

    /**
     * Create the Supabase Auth user for this email (already confirmed: the app sends
     * its own confirmation email) and return its uuid.
     *
     * An email may register more than once, so if the user already exists we sign in
     * with the given password to get the same uuid; a different password is rejected.
     */
    public function ensureUser(string $email, string $password, string $name): string
    {
        $key = config('services.supabase.service_role_key');

        $created = $this->client($key)->post('/auth/v1/admin/users', [
            'email' => $email,
            'password' => $password,
            'email_confirm' => true,
            'user_metadata' => ['full_name' => $name],
        ]);

        if ($created->successful()) {
            return $created->json('id');
        }

        if ($created->status() === 422 && $created->json('error_code') === 'email_exists') {
            $login = $this->client(config('services.supabase.anon_key'))
                ->post('/auth/v1/token?grant_type=password', ['email' => $email, 'password' => $password]);

            if ($login->successful()) {
                return $login->json('user.id');
            }

            throw ValidationException::withMessages([
                'email' => 'This email already has an account with a different password.',
            ]);
        }

        $created->throw();
    }

    private function client(string $key): PendingRequest
    {
        return Http::baseUrl(rtrim(config('services.supabase.url'), '/'))
            ->withHeaders(['apikey' => $key, 'Authorization' => 'Bearer '.$key])
            ->acceptJson()
            ->asJson()
            ->timeout(10);
    }
}
