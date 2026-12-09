<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer\Kiosk;

use ErnestDefoe\Kiosk\Service\Credits;
use ErnestDefoe\Pacer\Credits\CreditBank;
use Flarum\Http\UrlGenerator;
use Flarum\User\User;

/** Kiosk's "Posting in a tag" listing credits and posting passes. */
class KioskCreditBank implements CreditBank
{
    public function __construct(private readonly Credits $credits, private readonly UrlGenerator $url)
    {
    }

    public function holding(User $actor, array $tagIds): array
    {
        return $this->credits->holding($actor, 'post', $tagIds);
    }

    public function spend(User $actor, array $tagIds): bool
    {
        return $this->credits->spend($actor, 'post', $tagIds);
    }

    public function storeUrl(): ?string
    {
        return $this->url->to('forum')->route('kiosk.store');
    }
}
