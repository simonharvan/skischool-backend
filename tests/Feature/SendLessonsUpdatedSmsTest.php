<?php

namespace Tests\Feature;

use App\Client;
use App\Console\SmsSender;
use App\Lesson;
use App\LessonChange;
use App\LessonMessage;
use App\Message;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class SendLessonsUpdatedSmsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A lesson that was already announced by SMS 3 hours ago, then moved from 10:00 to 11:00.
     */
    private function movedLesson(Client $client, array $lessonOverrides = [], ?Carbon $changedAt = null): Lesson
    {
        $day = Carbon::now()->addDays(3);
        $lesson = Lesson::factory()->create(array_merge([
            'client_id' => $client->id,
            'from' => $day->copy()->setTime(11, 0),
            'to' => $day->copy()->setTime(12, 0),
        ], $lessonOverrides));

        $message = Message::create([
            'type' => Message::TYPE_CREATED, 'text' => 'x', 'phone' => $client->phone,
            'created_at' => Carbon::now()->subHours(3),
        ]);
        LessonMessage::create(['lesson_id' => $lesson->id, 'message_id' => $message->id]);

        foreach ([['from', 10, 11], ['to', 11, 12]] as [$field, $old, $new]) {
            LessonChange::create([
                'field' => $field,
                'old_value' => $day->copy()->setTime($old, 0)->toDateTimeString(),
                'new_value' => $day->copy()->setTime($new, 0)->toDateTimeString(),
                'lesson_id' => $lesson->id,
                'created_at' => $changedAt ?? Carbon::now()->subMinutes(45),
            ]);
        }

        return $lesson;
    }

    public function test_sends_sms_about_moved_lesson_and_stores_message()
    {
        $client = Client::factory()->create(['phone' => '+421900111222']);
        $lesson = $this->movedLesson($client);

        $this->mock(SmsSender::class, function (MockInterface $mock) use ($client) {
            $mock->shouldReceive('sendMessage')
                ->once()
                ->withArgs(fn ($phone, $text) => $phone === $client->phone
                    && str_contains($text, 'zmenil čas')
                    && str_contains($text, '10:00 - 11:00')
                    && str_contains($text, '11:00 - 12:00'))
                ->andReturn(true);
        });

        $this->artisan('send:lessonsUpdated')->assertExitCode(0);

        $this->assertDatabaseHas('messages', ['type' => Message::TYPE_UPDATED, 'phone' => $client->phone]);
        $this->assertSame(2, $lesson->messages()->count());
    }

    public function test_does_not_send_twice_for_the_same_change()
    {
        $client = Client::factory()->create();
        $this->movedLesson($client);
        $this->mock(SmsSender::class, fn (MockInterface $m) => $m->shouldReceive('sendMessage')->once()->andReturn(true));

        $this->artisan('send:lessonsUpdated')->assertExitCode(0);
        $this->artisan('send:lessonsUpdated')->assertExitCode(0);
    }

    public function test_skips_lessons_never_announced_paid_or_with_too_recent_change()
    {
        $client = Client::factory()->create();

        // never announced: no prior message
        $unannounced = $this->movedLesson($client);
        LessonMessage::where('lesson_id', $unannounced->id)->delete();

        $this->movedLesson($client, ['status' => Lesson::TYPE_PAID]);
        $this->movedLesson($client, [], Carbon::now()->subMinutes(5));

        $this->mock(SmsSender::class, fn (MockInterface $m) => $m->shouldNotReceive('sendMessage'));

        $this->artisan('send:lessonsUpdated')->assertExitCode(0);
    }

    public function test_skips_when_change_was_reverted()
    {
        $client = Client::factory()->create();
        $lesson = $this->movedLesson($client);
        LessonChange::where('lesson_id', $lesson->id)->get()->each(
            fn ($c) => $c->update(['old_value' => $c->new_value])
        );

        $this->mock(SmsSender::class, fn (MockInterface $m) => $m->shouldNotReceive('sendMessage'));

        $this->artisan('send:lessonsUpdated')->assertExitCode(0);
    }
}
