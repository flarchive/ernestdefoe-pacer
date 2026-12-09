<?php

declare(strict_types=1);

namespace ErnestDefoe\Pacer\Tests\integration;

use Carbon\Carbon;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Psr\Http\Message\ResponseInterface;

/**
 * Users: admin (1), MEMBER (2), MOD (3, in Mods), VIP (4, in group 5 "VIP").
 * Tags: General (1), Buy/Sell/Trade (2) with children Selling (3) and Buying (4).
 */
abstract class PacerTestCase extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected const MEMBER = 2;
    protected const MOD = 3;
    protected const VIP = 4;
    protected const VIP_GROUP = 5;
    protected const GENERAL = 1;
    protected const BST = 2;
    protected const SELLING = 3;
    protected const BUYING = 4;

    /** @var list<string> */
    protected array $pacerExtensions = ['flarum-tags', 'ernestdefoe-pacer'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension(...$this->pacerExtensions);

        // flarum/tags' own defaults are missing on a freshly installed test forum's first run.
        $this->setting('flarum-tags.min_primary_tags', '1');
        $this->setting('flarum-tags.max_primary_tags', '1');
        $this->setting('flarum-tags.min_secondary_tags', '0');
        $this->setting('flarum-tags.max_secondary_tags', '3');

        $hash = $this->normalUser()['password'];
        $this->prepareDatabase([
            'users' => [
                $this->normalUser(),
                ['id' => self::MOD, 'username' => 'mod', 'email' => 'mod@machine.local', 'password' => $hash, 'is_email_confirmed' => 1],
                ['id' => self::VIP, 'username' => 'vip', 'email' => 'vip@machine.local', 'password' => $hash, 'is_email_confirmed' => 1],
            ],
            'groups' => [['id' => self::VIP_GROUP, 'name_singular' => 'VIP', 'name_plural' => 'VIPs', 'is_hidden' => 0]],
            'group_user' => [['user_id' => self::MOD, 'group_id' => 4], ['user_id' => self::VIP, 'group_id' => self::VIP_GROUP]],
            'group_permission' => [
                ['group_id' => 3, 'permission' => 'startDiscussion'],
                ['group_id' => 3, 'permission' => 'discussion.reply'],
                ['group_id' => 3, 'permission' => 'discussion.tag'],
                ['group_id' => 4, 'permission' => 'discussion.tag'],
                ['group_id' => 4, 'permission' => 'discussion.hide'],
                // prepareDatabase empties the table first: the migration's default again.
                ['group_id' => 4, 'permission' => 'ernestdefoe-pacer.bypass'],
            ],
            'tags' => [
                ['id' => self::GENERAL, 'name' => 'General', 'slug' => 'general', 'position' => 0],
                ['id' => self::BST, 'name' => 'Buy/Sell/Trade', 'slug' => 'bst', 'position' => 1],
                ['id' => self::SELLING, 'name' => 'Selling', 'slug' => 'selling', 'position' => 0, 'parent_id' => self::BST],
                ['id' => self::BUYING, 'name' => 'Buying', 'slug' => 'buying', 'position' => 1, 'parent_id' => self::BST],
            ],
        ]);

        // The test forum's file cache outlives each test (and each database driver's run): start clean.
        $this->app()->getContainer()->make('cache.store')->flush();
    }

    /** @param array<string, mixed>|null $data */
    protected function api(string $method, string $path, ?int $as, ?array $data = null): ResponseInterface
    {
        $options = ['authenticatedAs' => $as];
        if ($data !== null) {
            $options['json'] = ['data' => $data];
        }

        return $this->send($this->request($method, '/api'.$path, $options));
    }

    /** @return array<string, mixed> */
    protected function json(ResponseInterface $response): array
    {
        $body = (string) $response->getBody();

        return (array) json_decode($body, true);
    }

    /**
     * @param list<int> $tags
     * @param array<string, mixed> $extra attributes
     */
    protected function start(int $as, array $tags, string $title = 'A listing', array $extra = []): ResponseInterface
    {
        // Past core's flood control (one post every few seconds).
        $this->database()->table('posts')->where('user_id', $as)->update(['created_at' => Carbon::now()->subMinute()]);

        return $this->api('POST', '/discussions', $as, [
            'type' => 'discussions',
            'attributes' => ['title' => $title, 'content' => 'Selling my old bike, barely used.', ...$extra],
            'relationships' => ['tags' => ['data' => array_map(fn (int $id): array => ['type' => 'tags', 'id' => (string) $id], $tags)]],
        ]);
    }

    /**
     * @param list<array{groupId: int, max: int|null, periodHours: int}> $groups
     * @return array<string, mixed>
     */
    protected function rule(int $tagId, int $max, int $periodHours, bool $children = true, array $groups = []): array
    {
        $response = $this->api('POST', '/pacer-rules', 1, [
            'type' => 'pacer-rules',
            'attributes' => ['tagId' => $tagId, 'max' => $max, 'periodHours' => $periodHours, 'includeChildren' => $children, 'groupLimits' => $groups],
        ]);
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());

        return $this->json($response)['data'];
    }

    protected function error(ResponseInterface $response): string
    {
        return (string) ($this->json($response)['errors'][0]['detail'] ?? '');
    }
}
