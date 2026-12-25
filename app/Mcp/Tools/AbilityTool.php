<?php

namespace App\Mcp\Tools;

use App\Mcp\TokenAbility;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tool;

abstract class AbilityTool extends Tool
{
    abstract protected function ability(): TokenAbility;

    /** A token without the ability does not see the tool and cannot call it. */
    public function shouldRegister(Request $request): bool
    {
        $user = $request->user();

        return $user instanceof User && $user->tokenCan($this->ability()->value);
    }
}
