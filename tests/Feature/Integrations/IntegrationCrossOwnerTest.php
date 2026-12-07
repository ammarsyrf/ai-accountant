<?php

declare(strict_types=1);

use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\IntegrationProvider;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Models\User;
use App\Support\Security\EncryptedCredential;

it('blocks cross-owner access to connected accounts, sync triggers, and disconnect', function (): void {
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    $accountB = ConnectedAccount::query()->create([
        'user_id' => $userB->id,
        'provider' => IntegrationProvider::Gmail,
        'display_name' => 'Owner B Gmail',
        'email_address' => 'b@gmail.com',
        'provider_account_id' => 'sub-b',
        'access_token_encrypted' => EncryptedCredential::fromPlaintext('secret')->ciphertext(),
        'status' => ConnectionStatus::Active,
    ]);

    $this->actingAs($userA)->getJson("/api/v1/integrations/{$accountB->id}")->assertForbidden();
    $this->actingAs($userA)->getJson("/api/v1/integrations/{$accountB->id}/sync-runs")->assertForbidden();
    $this->actingAs($userA)->postJson("/api/v1/integrations/{$accountB->id}/sync")->assertForbidden();
    $this->actingAs($userA)->postJson("/api/v1/integrations/{$accountB->id}/disconnect")->assertForbidden();
});
