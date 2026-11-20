<?php

declare(strict_types=1);

namespace Modules\Notification\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Notification\App\Enums\NotificationUserType;
use Modules\Notification\App\Models\Notification;
use Modules\User\App\Models\User;
use Tests\TestCase;

class NotificationEditableDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_payload_is_only_exposed_on_an_explicit_edit_read_with_update_permission(): void
    {
        $notification = $this->notification('first');
        $this->notification('second');
        $indexUrl = '/api/admin/v1/notifications';
        $detailUrl = $indexUrl.'/'.$notification->id;

        $this->actingAs($this->admin('reader', ['notifications.show']), 'admin-api');
        $this->getJson($detailUrl.'?include_data=1')
            ->assertOk()
            ->assertJsonMissingPath('data.data');
        $this->getJson($indexUrl.'?include_data=1')
            ->assertOk()
            ->assertJsonCount(2, 'data.data')
            ->assertJsonMissingPath('data.data.0.data')
            ->assertJsonMissingPath('data.data.1.data');

        $this->actingAs($this->admin('editor', ['notifications.show', 'notifications.update']), 'admin-api');
        $this->getJson($detailUrl)->assertOk()->assertJsonMissingPath('data.data');
        $this->getJson($detailUrl.'?include_data=1')
            ->assertOk()
            ->assertJsonPath('data.data.reference', '0012')
            ->assertJsonPath('data.data.active', false);
    }

    public function test_broadcast_and_edit_payloads_reload_with_their_json_types(): void
    {
        $admin = $this->admin('editor', ['notifications.show', 'notifications.send', 'notifications.update']);
        $this->actingAs($admin, 'admin-api');
        $data = ['reference' => '0012', 'enabled' => false, 'details' => (object) [], 'note' => '', 7 => 'key seven'];

        $this->postJson('/api/admin/v1/notifications/send-notification', [
            'user_type' => NotificationUserType::ADMIN->value,
            'user_ids' => [$admin->id],
            'title' => 'Saved payload',
            'message' => 'Database-only notification',
            'channels' => ['database'],
            'data' => $data,
        ])->assertOk();

        $id = Notification::query()->where('user_id', $admin->id)->sole()->id;
        $url = '/api/admin/v1/notifications/'.$id;
        $created = json_decode($this->getJson($url.'?include_data=1')->assertOk()->getContent(), flags: JSON_THROW_ON_ERROR)->data->data;
        $this->assertSame('0012', $created->reference);
        $this->assertSame(false, $created->enabled);
        $this->assertSame('key seven', $created->{'7'});
        $this->assertSame('', $created->note);
        $this->assertInstanceOf(\stdClass::class, $created->details);

        $data['reference'] = '0013';
        $data['targets'] = [3, null];
        $this->putJson($url, ['data' => $data])->assertOk();
        $reloaded = json_decode($this->getJson($url.'?include_data=1')->assertOk()->getContent(), flags: JSON_THROW_ON_ERROR)->data->data;
        $this->assertSame('0013', $reloaded->reference);
        $this->assertSame('', $reloaded->note);
        $this->assertSame([3, null], $reloaded->targets);
        $this->assertInstanceOf(\stdClass::class, $reloaded->details);
    }

    private function admin(string $name, array $permissions): Admin
    {
        $role = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_CUSTOM,
            'permissions' => $permissions,
        ]);

        return Admin::create([
            'name' => ucfirst($name),
            'username' => $name,
            'email' => $name.'@example.test',
            'phone' => $name === 'reader' ? '1000000003' : '1000000004',
            'password' => 'secret',
            'role_id' => $role->id,
            'is_active' => 1,
        ]);
    }

    private function notification(string $title): Notification
    {
        return Notification::create([
            'user_id' => 1,
            'user_type' => User::class,
            'channel' => 'database',
            'type' => 'custom',
            'status' => 'sent',
            'title' => $title,
            'message' => 'message',
            'data' => ['reference' => '0012', 'active' => false],
        ]);
    }
}
