<?php

namespace Tests\Feature;

use App\Client;
use App\Console\SmsSender;
use App\Lesson;
use App\LessonMessage;
use App\Message;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class SendLessonsCreatedSmsTest extends TestCase
{
    use RefreshDatabase;

    private function lessonFor(Client $client, array $overrides = []): Lesson
    {
        $from = Carbon::now()->addDays(3)->setTime(10, 0);

        $lesson = Lesson::factory()->create(array_merge([
            'client_id' => $client->id,
            'from' => $from,
            'to' => $from->copy()->addHour(),
        ], $overrides));

        Lesson::where('id', $lesson->id)->update(['created_at' => Carbon::now()->subHour()]);

        return $lesson->fresh();
    }

    public function test_sends_one_sms_per_client_and_stores_message()
    {
        $client = Client::factory()->create(['phone' => '+421900111222']);
        $a = $this->lessonFor($client);
        $b = $this->lessonFor($client);

        $this->mock(SmsSender::class, function (MockInterface $mock) use ($client) {
            $mock->shouldReceive('sendMessage')
                ->once()
                ->withArgs(fn ($phone, $text) => $phone === $client->phone
                    && str_contains($text, 'nasledujúce hodiny'))
                ->andReturn(true);
        });

        $this->artisan('send:lessonsCreated')->assertExitCode(0);

        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseHas('messages', ['type' => Message::TYPE_CREATED, 'phone' => $client->phone]);
        $this->assertDatabaseHas('lesson_messages', ['lesson_id' => $a->id]);
        $this->assertDatabaseHas('lesson_messages', ['lesson_id' => $b->id]);
    }

    public function test_does_not_store_message_when_sending_fails()
    {
        $client = Client::factory()->create();
        $this->lessonFor($client);

        $this->mock(SmsSender::class, fn (MockInterface $m) => $m->shouldReceive('sendMessage')->once()->andReturn(false));

        $this->artisan('send:lessonsCreated')->assertExitCode(0);

        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('lesson_messages', 0);
    }

    public function test_skips_lessons_that_already_have_a_message_or_are_paid_or_too_new()
    {
        $client = Client::factory()->create();

        $messaged = $this->lessonFor($client);
        $message = Message::create(['type' => Message::TYPE_CREATED, 'text' => 'x', 'phone' => $client->phone, 'created_at' => now()]);
        LessonMessage::create(['lesson_id' => $messaged->id, 'message_id' => $message->id]);

        $this->lessonFor($client, ['status' => Lesson::TYPE_PAID]);

        $tooNew = $this->lessonFor($client);
        Lesson::where('id', $tooNew->id)->update(['created_at' => Carbon::now()]);

        $this->mock(SmsSender::class, fn (MockInterface $m) => $m->shouldNotReceive('sendMessage'));

        $this->artisan('send:lessonsCreated')->assertExitCode(0);

        $this->assertDatabaseCount('messages', 1);
    }

    public function test_skips_clients_without_phone()
    {
        $client = Client::factory()->create(['phone' => null, 'phone_2' => null]);
        $this->lessonFor($client);

        $this->mock(SmsSender::class, fn (MockInterface $m) => $m->shouldNotReceive('sendMessage'));

        $this->artisan('send:lessonsCreated')->assertExitCode(0);
    }
}
