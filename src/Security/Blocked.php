<?php

declare(strict_types=1);

namespace Zifala\Carabdheer\Security;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class Blocked
{
    public static function response(Request $request): Response
    {
        return $request->expectsJson()
            ? response()->json(['message' => 'Request blocked.'], 403)
            : response('Request blocked.', 403, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
