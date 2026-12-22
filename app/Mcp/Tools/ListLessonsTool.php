<?php

namespace App\Mcp\Tools;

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

#[Name('list_lessons')]
#[Description('Lists lessons in a period, earliest first (default: today). Can be narrowed by instructor, client or paid status. Time off, which is stored as a lesson, is left out unless include_time_off is true.')]
#[IsReadOnly]
class ListLessonsTool extends Tool
{
    private const PER_PAGE = 50;

    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'from' => 'nullable|required_with:to|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'instructor' => 'nullable|string|max:100',
            'client' => 'nullable|string|max:100',
            'client_id' => 'nullable|integer',
            'status' => 'nullable|in:paid,unpaid',
            'include_time_off' => 'nullable|boolean',
            'page' => 'nullable|integer|min:1',
        ]);
        $from = $data['from'] ?? Carbon::now(config('skischool.local_timezone'))->toDateString();
        $to = $data['to'] ?? $from;
        $timeOffClient = config('skischool.free_time_client_name');

        $lessons = Lesson::query()
            ->with(['client', 'instructor' => fn ($q) => $q->withTrashed()])
            ->whereDate('from', '>=', $from)
            ->whereDate('from', '<=', $to)
            ->when(empty($data['include_time_off']), fn ($q) => $q->excludeTimeOff())
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($data['client_id'] ?? null, fn ($q, $id) => $q->where('client_id', $id))
            ->when($data['instructor'] ?? null, fn ($q, $name) => $q->whereHas(
                'instructor',
                fn ($i) => $i->withTrashed()->where('name', 'like', "%{$name}%")
            ))
            ->when($data['client'] ?? null, fn ($q, $text) => $q->where(
                fn ($w) => $w->where('name', 'like', "%{$text}%")->orWhereHas(
                    'client',
                    fn ($c) => $c->where('name', 'like', "%{$text}%")
                        ->orWhere('phone', 'like', "%{$text}%")
                        ->orWhere('email', 'like', "%{$text}%")
                )
            ))
            ->orderBy('from')->orderBy('id')
            ->paginate(self::PER_PAGE, ['*'], 'page', $data['page'] ?? 1);

        return Response::structured([
            'from' => $from,
            'to' => $to,
            'total' => $lessons->total(),
            'page' => $lessons->currentPage(),
            'last_page' => $lessons->lastPage(),
            'lessons' => $lessons->getCollection()->map(fn (Lesson $lesson) => [
                'id' => $lesson->id,
                'from' => substr($lesson->from, 0, 16),
                'to' => substr($lesson->to, 0, 16),
                'name' => $lesson->name,
                'type' => $lesson->type,
                'persons' => (int) $lesson->persons_count,
                'instructor' => $lesson->instructor?->name,
                'client_id' => $lesson->client_id,
                'client' => $lesson->client?->name,
                'phone' => $lesson->client?->phone,
                'price' => (float) $lesson->price,
                'status' => $lesson->status,
                'note' => $lesson->note,
                'time_off' => $lesson->client?->name === $timeOffClient,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->description('First day, YYYY-MM-DD. Default: today.'),
            'to' => $schema->string()->description('Last day, inclusive, YYYY-MM-DD. Default: the same as from.'),
            'instructor' => $schema->string()->description('Part of the instructor\'s name.'),
            'client' => $schema->string()->description('Part of the lesson name, or of the client\'s name, phone or e-mail.'),
            'client_id' => $schema->integer()->description('Client id, as returned by find_client.'),
            'status' => $schema->string()->enum(['paid', 'unpaid'])->description('Whether the client has paid.'),
            'include_time_off' => $schema->boolean()->description('Also list instructors\' time off. Default: false.'),
            'page' => $schema->integer()->description('Page of 50 lessons. Default: 1.'),
        ];
    }
}
