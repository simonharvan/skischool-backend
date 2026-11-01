<?php

namespace Database\Factories;

use App\Client;
use App\Instructor;
use App\Lesson;
use Illuminate\Database\Eloquent\Factories\Factory;

class LessonFactory extends Factory
{
    protected $model = Lesson::class;

    public function definition()
    {
        return [
            'from' => '2025-01-15 10:00:00',
            'to' => '2025-01-15 11:00:00',
            'name' => $this->faker->name(),
            'type' => 'ski',
            'price' => 20,
            'persons_count' => 1,
            'status' => Lesson::TYPE_UNPAID,
            'note' => null,
            'instructor_id' => Instructor::factory(),
            'client_id' => Client::factory(),
        ];
    }
}
