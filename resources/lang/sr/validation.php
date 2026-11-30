<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines contain the default error messages used by
    | the validator class. Some of these rules have multiple versions such
    | as the size rules. Feel free to tweak each of these messages here.
    |
    */

    'accepted' => 'Поље :attribute мора бити прихваћено.',
    'active_url' => 'Поље :attribute није исправан URL.',
    'after' => 'Поље :attribute мора бити датум послије :date.',
    'after_or_equal' => 'Поље :attribute мора бити датум једнак или послије :date.',
    'alpha' => 'Поље :attribute смије садржати само слова.',
    'alpha_dash' => 'Поље :attribute смије садржати само слова, бројеве, цртице и доње црте.',
    'alpha_num' => 'Поље :attribute смије садржати само слова и бројеве.',
    'array' => 'Поље :attribute мора бити низ.',
    'before' => 'Поље :attribute мора бити датум прије :date.',
    'before_or_equal' => 'Поље :attribute мора бити датум једнак или прије :date.',
    'between' => [
        'numeric' => 'Поље :attribute мора бити између :min и :max.',
        'file' => 'Датотека :attribute мора имати између :min и :max килобајта.',
        'string' => 'Поље :attribute мора имати између :min и :max знакова.',
        'array' => 'Поље :attribute мора имати између :min и :max ставки.',
    ],
    'boolean' => 'Поље :attribute мора бити тачно или нетачно.',
    'confirmed' => 'Потврда поља :attribute се не поклапа.',
    'date' => 'Поље :attribute није исправан датум.',
    'date_equals' => 'Поље :attribute мора бити датум једнак :date.',
    'date_format' => 'Поље :attribute не одговара формату :format.',
    'different' => 'Поља :attribute и :other морају бити различита.',
    'digits' => 'Поље :attribute мора имати :digits цифара.',
    'digits_between' => 'Поље :attribute мора имати између :min и :max цифара.',
    'dimensions' => 'Слика :attribute нема дозвољене димензије.',
    'distinct' => 'Поље :attribute има вриједност која се понавља.',
    'email' => 'Поље :attribute мора бити исправна адреса е-поште.',
    'ends_with' => 'Поље :attribute мора се завршавати једним од сљедећих: :values.',
    'exists' => 'Изабрана вриједност поља :attribute није исправна.',
    'file' => 'Поље :attribute мора бити датотека.',
    'filled' => 'Поље :attribute мора имати вриједност.',
    'gt' => [
        'numeric' => 'Поље :attribute мора бити веће од :value.',
        'file' => 'Датотека :attribute мора бити већа од :value килобајта.',
        'string' => 'Поље :attribute мора имати више од :value знакова.',
        'array' => 'Поље :attribute мора имати више од :value ставки.',
    ],
    'gte' => [
        'numeric' => 'Поље :attribute мора бити веће или једнако :value.',
        'file' => 'Датотека :attribute мора имати најмање :value килобајта.',
        'string' => 'Поље :attribute мора имати најмање :value знакова.',
        'array' => 'Поље :attribute мора имати :value ставки или више.',
    ],
    'image' => 'Поље :attribute мора бити слика.',
    'in' => 'Изабрана вриједност поља :attribute није исправна.',
    'in_array' => 'Поље :attribute не постоји у :other.',
    'integer' => 'Поље :attribute мора бити цијели број.',
    'ip' => 'Поље :attribute мора бити исправна IP адреса.',
    'ipv4' => 'Поље :attribute мора бити исправна IPv4 адреса.',
    'ipv6' => 'Поље :attribute мора бити исправна IPv6 адреса.',
    'json' => 'Поље :attribute мора бити исправан JSON текст.',
    'lt' => [
        'numeric' => 'Поље :attribute мора бити мање од :value.',
        'file' => 'Датотека :attribute мора бити мања од :value килобајта.',
        'string' => 'Поље :attribute мора имати мање од :value знакова.',
        'array' => 'Поље :attribute мора имати мање од :value ставки.',
    ],
    'lte' => [
        'numeric' => 'Поље :attribute мора бити мање или једнако :value.',
        'file' => 'Датотека :attribute смије имати највише :value килобајта.',
        'string' => 'Поље :attribute смије имати највише :value знакова.',
        'array' => 'Поље :attribute не смије имати више од :value ставки.',
    ],
    'max' => [
        'numeric' => 'Поље :attribute не смије бити веће од :max.',
        'file' => 'Датотека :attribute не смије бити већа од :max килобајта.',
        'string' => 'Поље :attribute не смије имати више од :max знакова.',
        'array' => 'Поље :attribute не смије имати више од :max ставки.',
    ],
    'mimes' => 'Поље :attribute мора бити датотека типа: :values.',
    'mimetypes' => 'Поље :attribute мора бити датотека типа: :values.',
    'min' => [
        'numeric' => 'Поље :attribute мора бити најмање :min.',
        'file' => 'Датотека :attribute мора имати најмање :min килобајта.',
        'string' => 'Поље :attribute мора имати најмање :min знакова.',
        'array' => 'Поље :attribute мора имати најмање :min ставки.',
    ],
    'not_in' => 'Изабрана вриједност поља :attribute није исправна.',
    'not_regex' => 'Формат поља :attribute није исправан.',
    'numeric' => 'Поље :attribute мора бити број.',
    'password' => 'Лозинка није тачна.',
    'present' => 'Поље :attribute мора постојати.',
    'regex' => 'Формат поља :attribute није исправан.',
    'required' => 'Поље :attribute је обавезно.',
    'required_if' => 'Поље :attribute је обавезно када је :other :value.',
    'required_unless' => 'Поље :attribute је обавезно осим ако је :other у :values.',
    'required_with' => 'Поље :attribute је обавезно када постоји :values.',
    'required_with_all' => 'Поље :attribute је обавезно када постоје :values.',
    'required_without' => 'Поље :attribute је обавезно када не постоји :values.',
    'required_without_all' => 'Поље :attribute је обавезно када не постоји ниједно од: :values.',
    'same' => 'Поља :attribute и :other морају бити иста.',
    'size' => [
        'numeric' => 'Поље :attribute мора бити :size.',
        'file' => 'Датотека :attribute мора имати :size килобајта.',
        'string' => 'Поље :attribute мора имати :size знакова.',
        'array' => 'Поље :attribute мора садржати :size ставки.',
    ],
    'starts_with' => 'Поље :attribute мора почињати једним од сљедећих: :values.',
    'string' => 'Поље :attribute мора бити текст.',
    'timezone' => 'Поље :attribute мора бити исправна временска зона.',
    'unique' => 'Вриједност поља :attribute је већ заузета.',
    'uploaded' => 'Отпремање датотеке :attribute није успјело.',
    'url' => 'Формат поља :attribute није исправан.',
    'uuid' => 'Поље :attribute мора бити исправан UUID.',

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | Here you may specify custom validation messages for attributes using the
    | convention "attribute.rule" to name the lines. This makes it quick to
    | specify a specific custom language line for a given attribute rule.
    |
    */

    'custom' => [
        'allsections.*.title.*' => [
            'max' => 'Наслов секције не смије имати више од :max знакова.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Attributes
    |--------------------------------------------------------------------------
    |
    | The following language lines are used to swap our attribute placeholder
    | with something more reader friendly such as "E-Mail Address" instead
    | of "email". This simply helps us make our message more expressive.
    |
    */

    'attributes' => [
        'email' => 'е-пошта',
        'password' => 'лозинка',
        'password_confirmation' => 'потврда лозинке',
        'first_name' => 'име',
        'last_name' => 'презиме',
        'name' => 'назив',
        'date' => 'датум',
        'phone' => 'телефон',
        'message' => 'порука',
        'subject' => 'предмет',
        'file' => 'датотека',
        'image' => 'слика',
        'from_date' => 'од датума',
        'to_date' => 'до датума',
        'location' => 'локација',
        'professor' => 'наставник',
    ],
];
