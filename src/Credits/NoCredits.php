<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer\Credits;

use Flarum\User\User;

/** Without Kiosk: nobody holds anything, so the limit is the limit. */
class NoCredits implements CreditBank
{
    public function holding(User $actor, array $tagIds): array
    {
        return [];
    }

    public function spend(User $actor, array $tagIds): bool
    {
        return false;
    }

    public function storeUrl(): ?string
    {
        return null;
    }
}
