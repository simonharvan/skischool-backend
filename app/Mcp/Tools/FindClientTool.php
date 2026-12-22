<?php

namespace App\Mcp\Tools;

use App\Client;
use App\Lesson;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('find_client')]
#[Description('Finds clients by part of their name, phone or e-mail, with contact details, the amount they still owe for lessons ("owes") and their latest lessons. Returns at most 10 clients with 20 lessons each; "total" says how many clients matched.')]
#[IsReadOnly]
class FindClientTool extends Tool
{
    private const MAX_CLIENTS = 10;

    private const MAX_LESSONS = 20;

    public function handle(Request $request): ResponseFactory
    {
        $search = $request->validate(['search' => 'required|string|min:2|max:100'])['search'];

        $query = Client::query()
            ->where('name', '<>', config('skischool.free_time_client_name'))
            ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")
                ->orWhere('phone_2', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%"));
        $total = $query->count();

        $clients = $query
            ->withCount('lessons')
            ->withSum(['lessons as owes' => fn ($q) => $q->where('status', Lesson::TYPE_UNPAID)], 'price')
            ->with(['lessons' => fn ($q) => $q->reorder('from', 'desc')->limit(self::MAX_LESSONS)
                ->with(['instructor' => fn ($i) => $i->withTrashed()])])
            ->orderBy('name')->orderBy('id')->limit(self::MAX_CLIENTS)->get();

        return Response::structured([
            'total' => $total,
            'clients' => $clients->map(fn (Client $client) => [
                'id' => $client->id,
                'name' => $client->name,
                'email' => $client->email,
                'phone' => $client->phone,
                'phone_2' => $client->phone_2,
                'owes' => round((float) $client->owes, 2),
                'lessons_total' => $client->lessons_count,
                'lessons' => $client->lessons->map(fn (Lesson $lesson) => [
                    'id' => $lesson->id,
                    'from' => substr($lesson->from, 0, 16),
                    'to' => substr($lesson->to, 0, 16),
                    'type' => $lesson->type,
                    'instructor' => $lesson->instructor?->name,
                    'price' => (float) $lesson->price,
                    'status' => $lesson->status,
                ])->values()->all(),
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Part of the name, phone or e-mail, at least 2 characters.')->required(),
        ];
    }
}
