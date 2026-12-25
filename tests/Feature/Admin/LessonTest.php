<?php

namespace Tests\Feature\Admin;

use App\Client;
use App\Instructor;
use App\Lesson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LessonTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $override = []): array
    {
        $instructor = Instructor::factory()->create();

        return ['lesson' => array_merge([
            'from' => '2025-01-15 10:00:00',
            'to' => '2025-01-15 11:00:00',
            'type' => 'ski',
            'price' => 20,
            'persons_count' => 2,
            'note' => 'hello',
            'instructor_id' => $instructor->id,
            'client' => ['name' => 'john doe', 'email' => 'john@doe.sk', 'phone' => '0900111222'],
        ], $override)];
    }

    public function test_requires_auth()
    {
        $this->getJson('/api/admin/lessons')->assertUnauthorized();
    }

    public function test_index_shape_and_date_filter()
    {
        $lesson = Lesson::factory()->create();
        Lesson::factory()->create(['from' => '2025-02-01 10:00:00', 'to' => '2025-02-01 11:00:00']);

        $this->getJson('/api/admin/lessons?date=2025-01-15', $this->adminHeaders())
            ->assertOk()
            ->assertJsonCount(1, 'lessons')
            ->assertJsonStructure(['lessons' => [[
                'id', 'from', 'to', 'name', 'type', 'price', 'status', 'persons_count', 'note',
                'instructor' => ['id', 'name', 'email', 'phone', 'gender', 'teaching'],
                'client' => ['id', 'name', 'email', 'phone', 'phone_2'],
                'is_time_off',
            ]]])
            ->assertJsonPath('lessons.0.id', $lesson->id)
            ->assertJsonPath('lessons.0.is_time_off', false);
    }

    public function test_index_filters_by_client()
    {
        $client = Client::factory()->create();
        Lesson::factory()->create(['client_id' => $client->id]);
        Lesson::factory()->create();

        $this->getJson('/api/admin/lessons?client=' . $client->id, $this->adminHeaders())
            ->assertOk()->assertJsonCount(1, 'lessons');
    }

    public function test_store_creates_lesson_and_client()
    {
        $this->postJson('/api/admin/lessons', $this->payload(), $this->adminHeaders())
            ->assertOk()
            ->assertJsonPath('lesson.name', 'John Doe')
            ->assertJsonPath('lesson.status', 'unpaid')
            ->assertJsonPath('lesson.persons_count', 2);

        $this->assertDatabaseHas('clients', ['name' => 'John Doe', 'email' => 'john@doe.sk']);
        $this->assertDatabaseCount('lessons', 1);
    }

    public function test_store_accepts_null_note_and_name()
    {
        $this->postJson('/api/admin/lessons', $this->payload(['note' => null]), $this->adminHeaders())
            ->assertOk()->assertJsonPath('lesson.note', null);
    }

    public function test_store_with_existing_client_id()
    {
        $client = Client::factory()->create();

        $this->postJson('/api/admin/lessons', $this->payload(['client' => ['id' => $client->id]]), $this->adminHeaders())
            ->assertOk();

        $this->assertDatabaseHas('lessons', ['client_id' => $client->id]);
        $this->assertDatabaseCount('clients', 1);
    }

    public function test_store_validates()
    {
        $this->postJson('/api/admin/lessons', ['lesson' => ['type' => 'x']], $this->adminHeaders())
            ->assertStatus(422);
    }

    public function test_store_unknown_instructor_404()
    {
        $this->postJson('/api/admin/lessons', $this->payload(['instructor_id' => 99999]), $this->adminHeaders())
            ->assertNotFound();
    }

    public function test_store_xxx_client_is_time_off()
    {
        $this->postJson('/api/admin/lessons', $this->payload(['client' => ['name' => 'xxx']]), $this->adminHeaders())
            ->assertOk();

        $lesson = Lesson::first();
        $this->assertSame('Xxx', $lesson->client->name);
        $this->getJson('/api/admin/lessons', $this->adminHeaders())
            ->assertJsonPath('lessons.0.is_time_off', true);
    }

    public function test_update_changes_lesson_and_logs_changes()
    {
        $lesson = Lesson::factory()->create();
        $other = Instructor::factory()->create();

        $this->putJson('/api/admin/lessons/' . $lesson->id, ['lesson' => [
            'from' => '2025-01-15 12:00:00',
            'to' => '2025-01-15 13:00:00',
            'price' => 30,
            'type' => 'snb',
            'note' => null,
            'name' => 'renamed person',
            'persons_count' => 3,
            'instructor_id' => $other->id,
        ]], $this->adminHeaders())
            ->assertOk()
            ->assertJsonPath('lesson.name', 'Renamed Person')
            ->assertJsonPath('lesson.instructor.id', $other->id)
            ->assertJsonPath('lesson.type', 'snb');

        $this->assertDatabaseHas('lesson_changes', ['lesson_id' => $lesson->id, 'field' => 'type']);
    }

    public function test_update_paid_lesson_keeps_it_paid_and_logs_the_old_price()
    {
        $lesson = Lesson::factory()->create(['status' => 'paid', 'price' => 35, 'note' => null]);

        $this->putJson('/api/admin/lessons/' . $lesson->id, ['lesson' => [
            'from' => '2025-01-15 12:00:00',
            'to' => '2025-01-15 14:00:00',
            'price' => 65,
            'type' => 'ski',
            'note' => null,
            'instructor_id' => $lesson->instructor_id,
        ]], $this->adminHeaders())
            ->assertOk()
            ->assertJsonPath('lesson.status', 'paid')
            ->assertJsonPath('lesson.price', 65);

        $this->assertDatabaseHas('lesson_changes', [
            'lesson_id' => $lesson->id, 'field' => 'price', 'old_value' => '35', 'new_value' => '65',
        ]);
    }

    public function test_update_can_add_and_clear_a_note()
    {
        $lesson = Lesson::factory()->create(['note' => null]);
        $update = fn ($note) => $this->putJson('/api/admin/lessons/' . $lesson->id, ['lesson' => [
            'from' => $lesson->from,
            'to' => $lesson->to,
            'price' => $lesson->price,
            'type' => $lesson->type,
            'note' => $note,
            'instructor_id' => $lesson->instructor_id,
        ]], $this->adminHeaders());

        $update('Bring a helmet')->assertOk()->assertJsonPath('lesson.note', 'Bring a helmet');
        $update(null)->assertOk()->assertJsonPath('lesson.note', null);

        $this->assertDatabaseHas('lesson_changes', [
            'lesson_id' => $lesson->id, 'field' => 'note', 'old_value' => '', 'new_value' => 'Bring a helmet',
        ]);
    }

    public function test_destroy_soft_deletes()
    {
        $lesson = Lesson::factory()->create();

        $this->deleteJson('/api/admin/lessons/' . $lesson->id, [], $this->adminHeaders())->assertOk();

        $this->assertSoftDeleted('lessons', ['id' => $lesson->id]);
    }

    public function test_prepare_pay_returns_unpaid_lessons_of_same_client()
    {
        $client = Client::factory()->create();
        $a = Lesson::factory()->create(['client_id' => $client->id]);
        Lesson::factory()->create(['client_id' => $client->id, 'status' => 'paid']);
        Lesson::factory()->create();

        $this->getJson("/api/admin/lessons/{$a->id}/prepare-pay", $this->adminHeaders())
            ->assertOk()->assertJsonCount(1, 'lessons');
    }

    public function test_pay_marks_paid_and_splits_price()
    {
        $client = Client::factory()->create();
        $a = Lesson::factory()->create(['client_id' => $client->id]);
        $b = Lesson::factory()->create(['client_id' => $client->id]);

        $this->postJson('/api/admin/lessons/pay', ['lesson' => ['ids' => [$a->id, $b->id], 'price' => 50]], $this->adminHeaders())
            ->assertOk();

        $this->assertDatabaseHas('lessons', ['id' => $a->id, 'status' => 'paid', 'price' => 25]);
        $this->assertDatabaseHas('lessons', ['id' => $b->id, 'status' => 'paid', 'price' => 25]);
    }

    public function test_delete_and_pay_are_visible_immediately_despite_cache()
    {
        $lesson = Lesson::factory()->create();
        $h = $this->adminHeaders();
        $url = '/api/admin/lessons?date=2025-01-15';

        $this->getJson($url, $h)->assertJsonCount(1, 'lessons');
        $this->postJson('/api/admin/lessons/pay', ['lesson' => ['ids' => [$lesson->id]]], $h)->assertOk();
        $this->getJson($url, $h)->assertJsonPath('lessons.0.status', 'paid');

        $this->deleteJson('/api/admin/lessons/' . $lesson->id, [], $h)->assertOk();
        $this->getJson($url, $h)->assertJsonCount(0, 'lessons');
    }

    public function test_client_update_is_visible_immediately_despite_cache()
    {
        $lesson = Lesson::factory()->create();
        $h = $this->adminHeaders();
        $url = '/api/admin/lessons?date=2025-01-15';

        $this->getJson($url, $h)->assertOk();
        $this->putJson('/api/admin/clients/' . $lesson->client_id, ['client' => ['name' => 'Changed Name']], $h)->assertOk();
        $this->getJson($url, $h)->assertJsonPath('lessons.0.client.name', 'Changed Name');
    }

    public function test_store_with_is_time_off_flag_uses_reserved_client_and_zero_price()
    {
        $this->postJson('/api/admin/lessons', $this->payload([
            'is_time_off' => true,
            'client' => ['name' => 'ignored'],
            'price' => 50,
        ]), $this->adminHeaders())
            ->assertOk()
            ->assertJsonPath('lesson.is_time_off', true)
            ->assertJsonPath('lesson.price', 0);
    }

    public function test_store_time_off_without_client_is_valid()
    {
        $payload = $this->payload(['is_time_off' => true]);
        unset($payload['lesson']['client']);

        $this->postJson('/api/admin/lessons', $payload, $this->adminHeaders())
            ->assertOk()->assertJsonPath('lesson.is_time_off', true);
    }

    public function test_update_toggle_time_off_on_and_off()
    {
        $lesson = Lesson::factory()->create();
        $h = $this->adminHeaders();
        $body = fn(array $extra) => ['lesson' => array_merge([
            'from' => '2025-01-15 10:00:00', 'to' => '2025-01-15 11:00:00', 'price' => 20,
            'type' => 'ski', 'note' => null, 'instructor_id' => $lesson->instructor_id,
        ], $extra)];

        $this->putJson('/api/admin/lessons/' . $lesson->id, $body(['is_time_off' => true]), $h)
            ->assertOk()
            ->assertJsonPath('lesson.is_time_off', true)
            ->assertJsonPath('lesson.price', 0);

        $client = Client::factory()->create();
        $this->putJson('/api/admin/lessons/' . $lesson->id, $body([
            'is_time_off' => false, 'price' => 25, 'client' => ['id' => $client->id],
        ]), $h)
            ->assertOk()
            ->assertJsonPath('lesson.is_time_off', false)
            ->assertJsonPath('lesson.client.id', $client->id);
    }

    public function test_update_toggle_off_requires_client()
    {
        $reserved = Client::factory()->create(['name' => config('skischool.free_time_client_name', 'Xxx')]);
        $lesson = Lesson::factory()->create(['client_id' => $reserved->id, 'price' => 0]);

        $this->putJson('/api/admin/lessons/' . $lesson->id, ['lesson' => [
            'from' => '2025-01-15 10:00:00', 'to' => '2025-01-15 11:00:00', 'price' => 20,
            'type' => 'ski', 'note' => null, 'instructor_id' => $lesson->instructor_id,
            'is_time_off' => false,
        ]], $this->adminHeaders())->assertStatus(422);
    }
}
