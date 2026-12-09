<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer\Tests\integration\api;

use ErnestDefoe\Pacer\Tests\integration\PacerTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * With Kiosk: a member at their limit may spend a "Posting in a tag" credit, only by choosing
 * to, and only once the discussion is saved. A posting pass covers them. Kiosk leaves the
 * limited tag to us (MeteredPosting): it does not lock it or charge for the free posts.
 */
class KioskCreditsTest extends PacerTestCase
{
    protected function setUp(): void
    {
        if (! class_exists(\ErnestDefoe\Kiosk\Extend\MeteredPosting::class)) {
            $this->markTestSkipped('Needs Kiosk 1.7 or later (Extend\MeteredPosting).');
        }

        $this->pacerExtensions = ['flarum-tags', 'ernestdefoe-kiosk', 'ernestdefoe-pacer'];

        parent::setUp();
    }

    /** @param array<string, mixed> $price */
    private function product(array $price): int
    {
        $response = $this->api('POST', '/kiosk/admin/products', 1, [
            'name' => 'Extra listing',
            'unlocks' => [['type' => 'post', 'targetId' => self::BST]],
            'prices' => [['amount' => '2.00', 'currency' => 'USD', ...$price]],
        ]);
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());

        return (int) $this->json($response)['data']['id'];
    }

    private function grant(int $productId, int $days = 0): void
    {
        $response = $this->api('POST', '/kiosk/admin/grants', 1, ['user' => 'normal', 'productId' => $productId, 'days' => $days]);
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());
    }

    private function credits(): int
    {
        return (int) $this->json($this->api('GET', '/pacer-allowances', self::MEMBER))['data']['attributes']['limits'][0]['credits'];
    }

    #[Test]
    public function a_credit_is_spent_only_when_chosen_and_only_past_the_limit(): void
    {
        $this->rule(self::BST, 1, 72);
        $product = $this->product(['kind' => 'one_off']);
        $this->grant($product);
        $this->grant($product);

        $this->assertSame([], $this->json($this->api('GET', '/', self::MEMBER))['data']['attributes']['kioskPostTags'], 'Kiosk does not lock a limited tag');

        $r = $this->start(self::MEMBER, [self::BST], 'Free listing');
        $this->assertSame(201, $r->getStatusCode(), (string) $r->getBody());
        $this->assertSame(2, $this->credits(), 'The free one cost nothing');

        $refused = $this->start(self::MEMBER, [self::BST], 'Second listing');
        $this->assertSame(422, $refused->getStatusCode(), 'Holding credits is not choosing to spend one');
        $this->assertSame(2, $this->credits());

        $this->assertSame(201, $this->start(self::MEMBER, [self::BST], 'Paid listing', ['pacerUseCredit' => true])->getStatusCode());
        $this->assertSame(1, $this->credits(), 'One spent');
        $this->assertSame(1, $this->database()->table('pacer_starts')->where('paid', true)->count());

        // A post that fails once the discussion row is written (an empty first post) rolls back:
        // nothing spent, nothing counted.
        $this->assertSame(422, $this->start(self::MEMBER, [self::BST], 'Empty listing', ['pacerUseCredit' => true, 'content' => ''])->getStatusCode());
        $this->assertSame(1, $this->credits());
        $this->assertSame(2, $this->database()->table('pacer_starts')->count());
        // Its lock lapses on its own within seconds; the test does not wait.
        $this->app()->getContainer()->make('cache.store')->getStore()->lock('ernestdefoe-pacer.user.'.self::MEMBER)->forceRelease();

        $this->assertSame(201, $this->start(self::MEMBER, [self::BST], 'Last credit', ['pacerUseCredit' => true])->getStatusCode());
        $this->assertSame(422, $this->start(self::MEMBER, [self::BST], 'Out of credits', ['pacerUseCredit' => true])->getStatusCode());
    }

    #[Test]
    public function a_posting_pass_lifts_the_limit_without_being_spent(): void
    {
        $this->rule(self::BST, 1, 72);
        $this->grant($this->product(['kind' => 'fixed_term', 'termDays' => 30]), 30);

        foreach (['First listing', 'Second listing', 'Third listing'] as $title) {
            $this->assertSame(201, $this->start(self::MEMBER, [self::BST], $title)->getStatusCode());
        }
        $this->assertSame(2, $this->database()->table('pacer_starts')->where('paid', true)->count(), 'Past the limit, the pass covered them');
    }
}
