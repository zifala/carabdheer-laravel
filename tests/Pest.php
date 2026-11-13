<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Zifala\Carabdheer\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

function sentEvents(): array
{
    $events = [];
    Http::recorded(function (Request $request) use (&$events) {
        $events = [...$events, ...($request->method() === 'POST' ? $request['events'] : [])];
    });

    return $events;
}
