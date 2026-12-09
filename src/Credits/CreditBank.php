<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer\Credits;

use Flarum\User\User;

/**
 * Something that lets a member post past the limit: Kiosk's listing credits and posting
 * passes when Kiosk is enabled (Kiosk\KioskCreditBank), nothing otherwise.
 */
interface CreditBank
{
    /**
     * What the member holds in each of these tags: one-time credits, and whether a pass
     * (unlimited posting while it lasts) covers it. Tags they hold nothing for are left out.
     * Asked once for every limited tag at a time.
     *
     * @param list<int> $tagIds
     * @return array<int, array{credits: int, pass: bool}> tag id => what they hold
     */
    public function holding(User $actor, array $tagIds): array;

    /**
     * Spend one credit for one of these tags (a pass is not spent). False when there was
     * nothing to spend.
     *
     * @param list<int> $tagIds
     */
    public function spend(User $actor, array $tagIds): bool;

    /** Where a member can buy more, or null when nothing sells them. */
    public function storeUrl(): ?string;
}
