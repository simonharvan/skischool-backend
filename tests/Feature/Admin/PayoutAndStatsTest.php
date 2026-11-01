<?php

namespace Tests\Feature\Admin;

use App\Instructor;
use App\Lesson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayoutAndStatsTest extends TestCase
{
    use RefreshDatabase;

    private function lessons(): array
    {
        $i = Instructor::factory()->create(['name' => 'Best One']);
        $a = Lesson::factory()->create(['instructor_id' => $i->id, 'price' => 40, 'persons_count' => 1,
            'from' => '2025-01-15 10:00:00', 'to' => '2025-01-15 12:00:00']);
        $b = Lesson::factory()->create(['instructor_id' => $i->id, 'price' => 30, 'persons_count' => 2, 'status' => 'paid',
            'from' => '2025-01-15 13:00:00', 'to' => '2025-01-15 13:30:00']);

        return [$i, $a, $b];
    }

    public function test_payout_index_computes_minutes_and_hides_paid_by_default()
    {
        [$i, $a, $b] = $this->lessons();
        Instructor::factory()->create(['email' => 'docasny@instruktor.sk']);
        $h = $this->adminHeaders();

        $this->getJson('/api/admin/payout?includePaid=true&from=2025-01-01&to=2025-01-31', $h)
            ->assertOk()
            ->assertJsonCount(1, 'payouts')
            ->assertJsonPath('payouts.0.stats.total', 150)
            ->assertJsonPath('payouts.0.stats.total_by_person.persons_1', 120)
            ->assertJsonPath('payouts.0.stats.total_by_person.persons_2', 30)
            ->assertJsonStructure(['payouts' => [['instructor' => ['id'], 'payouts', 'lessons', 'stats' => ['earned_approx', 'total', 'total_by_person']]]]);

        $this->postJson('/api/admin/payout', ['payout' => [
            'lesson_ids' => [$a->id], 'amount' => 20, 'instructor_id' => $i->id,
        ]], $h)->assertStatus(204);

        $this->getJson('/api/admin/payout?includePaid=false&from=2025-01-01&to=2025-01-31', $h)
            ->assertJsonPath('payouts.0.stats.total', 30);
        $this->getJson('/api/admin/payout?includePaid=true&from=2025-01-01&to=2025-01-31', $h)
            ->assertJsonPath('payouts.0.stats.total', 150)
            ->assertJsonPath('payouts.0.lessons.0.instructor_paid', true);
    }

    public function test_payout_store_unknown_instructor()
    {
        $this->postJson('/api/admin/payout', ['payout' => ['amount' => 1, 'instructor_id' => 999]], $this->adminHeaders())
            ->assertNotFound();
    }

    public function test_stats()
    {
        $this->lessons();

        $this->getJson('/api/admin/stats?from=2025-01-01&to=2025-01-31', $this->adminHeaders())
            ->assertOk()
            ->assertJsonPath('stats.duration', 150)
            ->assertJsonPath('stats.unpaid', 40)
            ->assertJsonPath('stats.paid', 30)
            ->assertJsonPath('stats.best_instructor', 'Best One')
            ->assertJsonPath('stats.best_instructor_duration', 150);
    }

    public function test_stats_counts_new_clients()
    {
        $this->lessons();

        $this->getJson('/api/admin/stats', $this->adminHeaders())->assertJsonPath('stats.clients', 2);
        $today = now()->format('Y-m-d');
        $this->getJson("/api/admin/stats?from=$today&to=$today", $this->adminHeaders())->assertJsonPath('stats.clients', 2);
        $this->getJson('/api/admin/stats?to=2000-01-01', $this->adminHeaders())->assertJsonPath('stats.clients', 0);
    }

    public function test_stats_empty()
    {
        $this->getJson('/api/admin/stats', $this->adminHeaders())
            ->assertOk()->assertJsonPath('stats.best_instructor', null);
    }

    public function test_instructors_stats()
    {
        $this->lessons();

        $this->getJson('/api/admin/instructors-stats?from=2025-01-01&to=2025-01-31', $this->adminHeaders())
            ->assertOk()
            ->assertJsonPath('stats.0.name', 'Best One')
            ->assertJsonPath('stats.0.total', 70)
            ->assertJsonPath('stats.0.duration_by_persons.persons_1', 120)
            ->assertJsonPath('stats.0.duration_by_persons.persons_2', 30);
    }
}
