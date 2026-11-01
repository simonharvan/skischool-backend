<?php

namespace App\Http\Requests\Api;

use Illuminate\Validation\Rule;

class UpdateLesson extends ApiRequest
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
        return [
            'is_time_off' => 'boolean',
            'client.id' => 'numeric',
            'client.name' => 'string',
            'client.email' => 'nullable|email',
            'client.phone' => 'nullable|string',
            'client.phone_2' => 'nullable|string',
            'from' => 'required|date',
            'to' => 'required|date',
            'name' => 'string|max:255',
            'type' => 'required|in:ski,snb',
            'price' => [Rule::requiredIf(!$this->boolean('lesson.is_time_off')), 'numeric'],
            'persons_count' => 'numeric|min:1|max:4',
            'status' => 'in:unpaid,paid',
            'note' => 'nullable|string',
            'instructor_id' => 'required|numeric',
        ];
    }
}
