<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** A form sent again with the same Idempotency-Key (slow line, second tap) gets the first answer, not a second record. */
class SaveOnce
{
    public function handle(Request $request, Closure $next)
    {
        $key = $request->header('Idempotency-Key');
        if (! $key || ! $request->isMethod('POST')) {
            return $next($request);
        }
        $key = 'once:'.hash('sha256', $request->user()->id.'|'.$request->path().'|'.$key);

        return Cache::lock("$key:lock", 60)->block(20, function () use ($key, $request, $next) {
            if ($saved = Cache::get($key)) {
                return new JsonResponse($saved['body'], $saved['status'], json: true);
            }
            $response = $next($request);
            if ($response->isSuccessful()) {
                Cache::put($key, ['body' => $response->getContent(), 'status' => $response->getStatusCode()], now()->addDay());
            }

            return $response;
        });
    }
}
