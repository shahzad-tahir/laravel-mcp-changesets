<?php

namespace App\Console\Commands;

use App\Mcp\TokenAbility;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('mcp:token {email : Whose token it is} {--name=assistant : Shown in the change set history} {--read-only : Leave out the ability to propose changes} {--days=30 : Days until it expires}')]
#[Description('Create a token for an MCP client')]
class CreateMcpToken extends Command
{
    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();
        $days = (int) $this->option('days');

        if ($user === null || $days < 1) {
            $this->error($user === null ? 'No user has this email address.' : '--days must be 1 or more.');

            return self::FAILURE;
        }

        $abilities = $this->option('read-only') ? [TokenAbility::ReadCatalog] : TokenAbility::cases();

        $token = $user->createToken(
            $this->option('name'),
            array_map(fn (TokenAbility $ability) => $ability->value, $abilities),
            now()->addDays($days),
        );

        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}
