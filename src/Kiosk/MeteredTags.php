<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer\Kiosk;

use ErnestDefoe\Pacer\Rules;

/**
 * Tags Pacer meters, for Kiosk: there Kiosk neither locks posting nor spends a credit on its
 * own; Pacer asks for a credit only when a member is over their limit.
 */
class MeteredTags
{
    public function __construct(private readonly Rules $rules)
    {
    }

    /** @return list<int> */
    public function __invoke(): array
    {
        return $this->rules->tagIds();
    }
}
