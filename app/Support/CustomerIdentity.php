<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CustomerIdentity
{
    public const COOKIE = 'sparkle_customer';

    public function current(Request $request): ?Customer
    {
        $token = $request->cookie(self::COOKIE);

        return $token ? Customer::query()->where('token_hash', hash('sha256', $token))->first() : null;
    }

    /** @return array{0: Customer, 1: string} */
    public function create(): array
    {
        $token = Str::random(80);
        $customer = Customer::query()->create(['token_hash' => hash('sha256', $token)]);

        return [$customer, $token];
    }
}
