<?php

namespace App\Mcp\Tools;

use App\Mcp\Support\Present;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('ki-vagyok')]
#[Title('Ki vagyok?')]
#[Description('A bejelentkezett kikötő-felhasználó adatai (név, e-mail, szerep, állandó azonosító) és a mai dátum. Akkor használd, ha tudnod kell, kinek a nevében dolgozol.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsOpenWorld(false)]
class KiVagyokTool extends KikotoTool
{
    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        return Response::structured([
            'felhasznalo_id' => $user->id,
            'nev' => $user->name,
            'email' => $user->email,
            'szerep' => Present::label($user->role),
            'ma' => $this->today()->toDateString(),
            'idozona' => config('app.timezone'),
            'kikoto' => config('app.url'),
        ]);
    }
}
