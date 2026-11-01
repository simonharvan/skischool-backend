<?php

namespace Tests\Feature;

use App\Instructor;
use App\Lesson;
use App\SkiSchool\Notifications\CreatedLesson;
use NotificationChannels\Fcm\FcmMessage;
use Tests\TestCase;

class CreatedLessonNotificationTest extends TestCase
{
    public function test_builds_fcm_message_with_title_and_body()
    {
        $lesson = new Lesson(['from' => '2025-01-15 10:00:00', 'to' => '2025-01-15 11:30:00', 'name' => 'Test', 'type' => 'ski']);

        $message = (new CreatedLesson($lesson))->toFcm(new Instructor);

        $this->assertInstanceOf(FcmMessage::class, $message);
        $json = json_encode($message);
        $this->assertStringContainsString('Hodina s Test (ski)', $json);
        $this->assertStringContainsString('10:00 - 11:30', $json);
    }
}
