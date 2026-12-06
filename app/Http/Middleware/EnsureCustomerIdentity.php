<?php

namespace App\Http\Middleware;

use App\Support\CustomerIdentity;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCustomerIdentity
{
    public function __construct(private readonly CustomerIdentity $identity) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->identity->current($request)) {
            return $next($request);
        }

        [$customer, $token] = $this->identity->create();
        $request->attributes->set('sparkle_customer', $customer);
        $response = $next($request);

        return $response->withCookie(cookie(CustomerIdentity::COOKIE, $token, 60 * 24 * 365, '/', null, $request->isSecure(), true, false, 'lax'));
    }
}
