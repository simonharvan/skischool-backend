<?php

namespace App\Http\Requests\Api;

use Illuminate\Validation\Rule;

class CreateLesson extends ApiRequest
{
    /**
     * Get data to be validated from the request.
     *
     * @return array
     */
    public function validationData()
    {
        return $this->get('lesson') ?: [];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $timeOff = $this->boolean('lesson.is_time_off');
        $hasClientName = !empty($this->input('lesson.client.name'));
        $hasClientId = !empty($this->input('lesson.client.id'));

        return [
            'is_time_off' => 'boolean',
            'from' => 'required|date',
            'to' => 'required|date',
            'name' => 'string|max:255',
            'type' => 'required|in:ski,snb',
            'price' => [Rule::requiredIf(!$timeOff), 'numeric'],
            'persons_count' => 'numeric|min:1|max:4',
            'note' => 'nullable|string',
            'client.id' => [Rule::requiredIf(!$timeOff && !$hasClientName), 'numeric'],
            'client.name' => [Rule::requiredIf(!$timeOff && !$hasClientId), 'string'],
            'client.email' => 'email',
            'client.phone' => 'string',
            'client.phone_2' => 'string',
            'instructor_id' => 'required|numeric',
        ];
    }
}
