<?php

namespace Tests\Feature\Admin;

use App\Attendance;
use App\Instructor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_store_index_and_bulk_destroy()
    {
        $a = Instructor::factory()->create();
        $b = Instructor::factory()->create();
        $h = $this->adminHeaders();

        $this->postJson('/api/admin/attendance/bulk', ['attendances' => [
            'instructor_ids' => [$a->id, $b->id], 'from' => '2025-01-15 08:30:00', 'to' => '2025-01-15 16:00:00',
        ]], $h)->assertOk();

        // idempotent
        $this->postJson('/api/admin/attendance/bulk', ['attendances' => [
            'instructor_ids' => [$a->id], 'from' => '2025-01-15 08:30:00', 'to' => '2025-01-15 16:00:00',
        ]], $h)->assertOk();
        $this->assertDatabaseCount('attendances', 2);

        $this->getJson('/api/admin/attendance?date=2025-01-15', $h)
            ->assertOk()->assertJsonCount(2, 'attendances')
            ->assertJsonStructure(['attendances' => [['id', 'from', 'to', 'instructor' => ['id', 'name']]]]);

        $this->deleteJson('/api/admin/attendance/bulk', ['attendances' => [
            'instructor_ids' => [$a->id], 'date' => '2025-01-15',
        ]], $h)->assertOk();

        $this->getJson('/api/admin/attendance?date=2025-01-15', $h)->assertJsonCount(1, 'attendances');
    }

    public function test_bulk_store_unknown_instructor_404()
    {
        $this->postJson('/api/admin/attendance/bulk', ['attendances' => [
            'instructor_ids' => [9999], 'from' => '2025-01-15 08:30:00', 'to' => '2025-01-15 16:00:00',
        ]], $this->adminHeaders())->assertNotFound();
    }
}
