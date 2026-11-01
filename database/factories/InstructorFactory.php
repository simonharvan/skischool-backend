<?php

namespace Database\Factories;

use App\Instructor;
use Illuminate\Database\Eloquent\Factories\Factory;

class InstructorFactory extends Factory
{
    protected $model = Instructor::class;

    public function definition()
    {
        return [
            'name' => $this->faker->name(),
            'email' => $this->faker->unique()->safeEmail(),
            'phone' => $this->faker->unique()->numerify('+421 9## ### ###'),
            'gender' => $this->faker->randomElement(['male', 'female']),
            'teaching' => $this->faker->randomElement(['ski', 'snb', 'both']),
            'password' => 'password',
        ];
    }
}
