<?php

namespace App\Models\Feeds;

use App\Services\HomeFeedService;

/**
 * Home page feed. Content lives in resources/data/home.json
 * and is edited at /admin/home.
 */
class Index implements FeedInterface
{
    private HomeFeedService $store;

    public function __construct(HomeFeedService $store)
    {
        $this->store = $store;
    }

    public function getData(): array
    {
        return $this->store->cards();
    }

    public function getText(): array
    {
        return $this->store->paragraphs();
    }
}
