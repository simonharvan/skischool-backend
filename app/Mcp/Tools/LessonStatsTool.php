<?php

namespace App\Mcp\Tools;

use App\Http\Controllers\Api\LessonsTimeHelper;
use App\Instructor;
use App\Lesson;
use Carbon\Carbon;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Illuminate\Support\Collection;

#[Name('lesson_stats')]
#[Description('Number of lessons, hours taught, and what clients have paid and still owe in a period (default: this month), in total and per instructor. Includes lessons that are booked but have not taken place yet; time off is not counted.')]
#[IsReadOnly]
class LessonStatsTool extends Tool
{
    use LessonsTimeHelper;

    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'from' => 'nullable|required_with:to|date_format:Y-m-d',
            'to' => 'nullable|required_with:from|date_format:Y-m-d|after_or_equal:from',
        ]);
        $today = Carbon::now(config('skischool.local_timezone'));
        $from = $data['from'] ?? $today->copy()->startOfMonth()->toDateString();
        $to = $data['to'] ?? $today->copy()->endOfMonth()->toDateString();

        $lessons = Lesson::query()
            ->excludeTimeOff()
            ->whereDate('from', '>=', $from)
            ->whereDate('from', '<=', $to)
            ->get();
        $names = Instructor::withTrashed()->whereIn('id', $lessons->pluck('instructor_id')->unique())->pluck('name', 'id');

        return Response::structured([
            'from' => $from,
            'to' => $to,
            ...$this->totals($lessons),
            'instructors' => $lessons->groupBy('instructor_id')
                ->map(fn (Collection $own, int $id) => ['name' => $names[$id] ?? null, ...$this->totals($own)])
                ->sortByDesc('hours')->values()->all(),
        ]);
    }

    /**
     * @return array{lessons: int, hours: float, paid: float, unpaid: float}
     */
    private function totals(Collection $lessons): array
    {
        return [
            'lessons' => $lessons->count(),
            'hours' => round($this->getTotalTime($lessons) / 60, 2),
            'paid' => round((float) $lessons->where('status', Lesson::TYPE_PAID)->sum('price'), 2),
            'unpaid' => round((float) $lessons->where('status', Lesson::TYPE_UNPAID)->sum('price'), 2),
        ];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->description('First day, YYYY-MM-DD. Give both days or neither.'),
            'to' => $schema->string()->description('Last day, inclusive, YYYY-MM-DD.'),
        ];
    }
}
