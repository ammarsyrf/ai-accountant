<?php

declare(strict_types=1);

use App\Domains\Integrations\Jobs\SyncConnectedAccountJob;

it('defaults historical range safely for jobs queued before the upgrade', function (): void {
    $class = SyncConnectedAccountJob::class;
    $oldPayload = 'O:'.strlen($class).':"'.$class.'":1:{s:9:"syncRunId";i:42;}';
    $job = unserialize($oldPayload, ['allowed_classes' => [$class]]);

    expect($job->syncRunId)->toBe(42)->and($job->lookbackDays)->toBeNull();
});
