<?php

namespace App\Mcp\Tools;

use App\Attendance;
use App\Instructor;
use App\Lesson;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('find_free_instructors')]
#[Description('For a day and time, sorts instructors into: free (at work for the whole time, no lesson), busy (has a lesson or time off then) and not_at_work (no attendance recorded that covers the time). If attendance has not been entered for the day yet, everyone without a lesson is in not_at_work.')]
#[IsReadOnly]
class FindFreeInstructorsTool extends Tool
{
    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'start' => 'required|date_format:H:i',
            'end' => 'required|date_format:H:i|after:start',
            'type' => 'nullable|in:ski,snb',
        ]);
        $from = "{$data['date']} {$data['start']}:00";
        $to = "{$data['date']} {$data['end']}:00";

        $busyIds = Lesson::query()->where('from', '<', $to)->where('to', '>', $from)->pluck('instructor_id')->flip();
        $atWorkIds = Attendance::query()->where('from', '<=', $from)->where('to', '>=', $to)->pluck('instructor_id')->flip();

        $groups = Instructor::query()
            ->where('email', '<>', config('skischool.placeholder_instructor_email'))
            ->when($data['type'] ?? null, fn ($q, $type) => $q->whereIn('teaching', [$type, 'both']))
            ->orderBy('name')->get()
            ->groupBy(fn (Instructor $instructor) => match (true) {
                $busyIds->has($instructor->id) => 'busy',
                $atWorkIds->has($instructor->id) => 'free',
                default => 'not_at_work',
            })
            ->map(fn ($instructors) => $instructors->map(fn (Instructor $instructor) => [
                'id' => $instructor->id,
                'name' => $instructor->name,
                'phone' => $instructor->phone,
                'teaching' => $instructor->teaching,
            ])->values()->all());

        return Response::structured([
            'from' => substr($from, 0, 16),
            'to' => substr($to, 0, 16),
            'attendance_entered_for_day' => Attendance::query()->whereDate('from', $data['date'])->exists(),
            'free' => $groups->get('free', []),
            'busy' => $groups->get('busy', []),
            'not_at_work' => $groups->get('not_at_work', []),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()->description('YYYY-MM-DD.')->required(),
            'start' => $schema->string()->description('Start time, HH:MM.')->required(),
            'end' => $schema->string()->description('End time, HH:MM.')->required(),
            'type' => $schema->string()->enum(['ski', 'snb'])->description('Only instructors who teach this.'),
        ];
    }
}
