<?php

declare(strict_types=1);

use App\Domains\Ingestion\Connectors\GmailMessageFetcher;
use App\Domains\Integrations\Models\ConnectedAccount;
use Illuminate\Support\Facades\Http;

it('keeps the Gmail search fixed across pages and advances only after the final page', function (): void {
    config()->set('ingestion.provider_domains', ['bca.co.id']);
    Http::fake(function ($request) {
        if (str_contains($request->url(), '/messages/')) {
            $id = str_ends_with($request->url(), '/older?format=full') ? 'older' : 'newer';
            return Http::response(['id' => $id, 'internalDate' => $id === 'older' ? '1700000000000' : '1700000100000', 'payload' => []]);
        }
        return isset($request['pageToken'])
            ? Http::response(['messages' => [['id' => 'older']]])
            : Http::response(['messages' => [['id' => 'newer']], 'nextPageToken' => 'next-page']);
    });

    $fetcher = app(GmailMessageFetcher::class);
    $first = $fetcher->fetchMessages(new ConnectedAccount(), 'token', null);
    $second = $fetcher->fetchMessages(new ConnectedAccount(), 'token', $first->nextCursor);
    $lists = Http::recorded()->filter(fn ($pair) => ! str_contains($pair[0]->url(), '/messages/'))->values();

    expect($first->hasMore)->toBeTrue()
        ->and($second->hasMore)->toBeFalse()
        ->and($lists[0][0]['q'])->toBe($lists[1][0]['q'])
        ->and($lists[1][0]['pageToken'])->toBe('next-page')
        ->and(json_decode($second->nextCursor, true)['after_timestamp'])->toBe(1700000099);
});
