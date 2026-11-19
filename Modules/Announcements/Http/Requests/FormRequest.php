<?php

namespace TypiCMS\Modules\Announcements\Http\Requests;

use Illuminate\Support\Str;
use TypiCMS\Modules\Core\Http\Requests\AbstractFormRequest;

class FormRequest extends AbstractFormRequest
{
    public function rules()
    {
        return [
            'image_id' => 'nullable|integer',
            'title.*' => 'nullable|max:255',
            'slug.*' => 'nullable|alpha_dash|max:255|required_if:status.*,1|required_with:title.*',
            'status.*' => 'boolean',
            'summary.*' => 'nullable',
            'body.*' => 'nullable',
            'professor.*' => 'nullable|max:255',
            'highlight.*' => 'nullable',
            'location.*' => 'nullable|max:255',
            'announcement_category_id' => 'nullable|integer',
            'year' => 'required|max:255',
            'program' => 'nullable|max:255',
            'date'=>'date',
            'expiry' => 'required|date|after_or_equal:date',
        ];
    }

    public function messages()
    {
        return array_merge(parent::messages(), [
            'year.required' => __('Select a year.'),
            'expiry.required' => __('Enter the expiry date.'),
            'expiry.date' => __('Enter a valid expiry date.'),
            'expiry.after_or_equal' => __('The expiry date cannot be before the publication date.'),
        ]);
    }

    public function attributes()
    {
        return array_merge(parent::attributes(), [
            'date' => Str::lower(__('Publication date')),
            'expiry' => Str::lower(__('Expiry date')),
        ]);
    }

    /**
     * The program checkboxes are stored as JSON. The form always sends "program"
     * (a hidden input), so unticking every box on edit stores an empty list.
     */
    public function validated($key = null, $default = null)
    {
        $data = parent::validated();

        if (array_key_exists('program', $data)) {
            $data['program'] = json_encode((array) $data['program']);
        }

        return data_get($data, $key, $default);
    }
}
