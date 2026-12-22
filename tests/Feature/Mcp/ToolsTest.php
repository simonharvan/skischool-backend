<?php

namespace Tests\Feature\Mcp;

use App\Attendance;
use App\Client;
use App\Instructor;
use App\Lesson;
use App\Mcp\Servers\SkiSchoolServer;
use App\Mcp\Tools\FindClientTool;
use App\Mcp\Tools\FindFreeInstructorsTool;
use App\Mcp\Tools\LessonStatsTool;
use App\Mcp\Tools\ListLessonsTool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ToolsTest extends TestCase
{
    use RefreshDatabase;

    private Instructor $jana;
    private Client $novak;

    protected function setUp(): void
    {
        parent::setUp();
        $this->jana = Instructor::factory()->create(['name' => 'Jana', 'teaching' => 'both']);
        $this->novak = Client::factory()->create(['name' => 'Peter Novák', 'phone' => '+421900111222']);
        // 10:00-11:00 unpaid, 13:00-14:30 paid
        $this->lesson('10:00', '11:00', ['price' => 35]);
        $this->lesson('13:00', '14:30', ['price' => 50, 'status' => 'paid']);
        $timeOff = Client::factory()->create(['name' => config('skischool.free_time_client_name')]);
        $this->lesson('15:00', '16:00', ['price' => 0, 'client_id' => $timeOff->id]);
    }

    private function lesson(string $from, string $to, array $over = []): Lesson
    {
        return Lesson::factory()->create($over + [
            'from' => "2026-12-22 {$from}:00", 'to' => "2026-12-22 {$to}:00",
            'instructor_id' => $this->jana->id, 'client_id' => $this->novak->id,
        ]);
    }

    public function test_list_lessons_filters_and_hides_time_off()
    {
        $day = ['from' => '2026-12-22'];

        SkiSchoolServer::tool(ListLessonsTool::class, $day)->assertOk()->assertStructuredContentPaths([
            'total' => 2, 'lessons.0.from' => '2026-12-22 10:00', 'lessons.0.instructor' => 'Jana', 'lessons.0.client' => 'Peter Novák',
        ]);
        SkiSchoolServer::tool(ListLessonsTool::class, $day + ['include_time_off' => true])
            ->assertStructuredContentPaths(['total' => 3, 'lessons.2.time_off' => true]);
        SkiSchoolServer::tool(ListLessonsTool::class, $day + ['status' => 'unpaid', 'client' => '900111', 'instructor' => 'jan'])
            ->assertStructuredContentPath('total', 1);
        SkiSchoolServer::tool(ListLessonsTool::class, ['from' => '2026-12-23'])->assertStructuredContentPath('total', 0);
        SkiSchoolServer::tool(ListLessonsTool::class, ['from' => 'zajtra'])->assertHasErrors();
    }

    public function test_default_day_is_the_local_one()
    {
        $this->travelTo('2026-12-21 23:30:00'); // UTC; already the 22nd in Bratislava

        SkiSchoolServer::tool(ListLessonsTool::class, [])->assertStructuredContentPaths(['from' => '2026-12-22', 'total' => 2]);
    }

    public function test_find_free_instructors()
    {
        $snowboarder = Instructor::factory()->create(['name' => 'Karol', 'teaching' => 'snb']);
        Instructor::factory()->create(['name' => 'Doma', 'teaching' => 'ski']);
        Instructor::factory()->create(['email' => config('skischool.placeholder_instructor_email')]);
        foreach ([$this->jana, $snowboarder] as $instructor) {
            Attendance::create(['from' => '2026-12-22 08:30:00', 'to' => '2026-12-22 16:00:00', 'instructor_id' => $instructor->id]);
        }
        $find = fn (string $start, string $end, array $more = []) => SkiSchoolServer::tool(
            FindFreeInstructorsTool::class,
            ['date' => '2026-12-22', 'start' => $start, 'end' => $end] + $more
        )->assertOk();

        $find('10:30', '11:30')->assertStructuredContentPaths(['busy.0.name' => 'Jana', 'free.0.name' => 'Karol', 'not_at_work.0.name' => 'Doma'])
            ->assertStructuredContentCount(1, 'not_at_work');
        $find('11:00', '13:00')->assertStructuredContentCount(2, 'free'); // touching lessons do not overlap
        $find('15:00', '15:30')->assertStructuredContentPath('busy.0.name', 'Jana'); // time off
        $find('15:30', '16:30')->assertStructuredContentCount(0, 'free'); // attendance ends at 16:00
        $find('10:30', '11:30', ['type' => 'ski'])->assertStructuredContentCount(0, 'free');
    }

    public function test_find_client_shows_what_they_owe()
    {
        SkiSchoolServer::tool(FindClientTool::class, ['search' => 'novák'])->assertOk()->assertStructuredContentPaths([
            'total' => 1, 'clients.0.owes' => 35, 'clients.0.lessons_total' => 2, 'clients.0.lessons.0.from' => '2026-12-22 13:00',
        ]);
        SkiSchoolServer::tool(FindClientTool::class, ['search' => config('skischool.free_time_client_name')])
            ->assertStructuredContentPath('total', 0);
    }

    public function test_lesson_stats()
    {
        SkiSchoolServer::tool(LessonStatsTool::class, ['from' => '2026-12-22', 'to' => '2026-12-22'])->assertOk()->assertStructuredContentPaths([
            'lessons' => 2, 'hours' => 2.5, 'paid' => 50, 'unpaid' => 35, 'instructors.0.name' => 'Jana', 'instructors.0.hours' => 2.5,
        ]);
    }

    public function test_tools_only_run_select_queries()
    {
        DB::enableQueryLog();

        SkiSchoolServer::tool(ListLessonsTool::class, [])->assertOk();
        SkiSchoolServer::tool(FindFreeInstructorsTool::class, ['date' => '2026-12-22', 'start' => '10:00', 'end' => '11:00'])->assertOk();
        SkiSchoolServer::tool(FindClientTool::class, ['search' => 'novák'])->assertOk();
        SkiSchoolServer::tool(LessonStatsTool::class, [])->assertOk();

        $queries = array_column(DB::getQueryLog(), 'query');
        $this->assertNotEmpty($queries);
        foreach ($queries as $query) {
            $this->assertMatchesRegularExpression('/^\(?select/', $query);
        }
    }
}
