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

    'accepted' => 'Polje :attribute mora biti prihvaćeno.',
    'active_url' => 'Polje :attribute nije ispravan URL.',
    'after' => 'Polje :attribute mora biti datum poslije :date.',
    'after_or_equal' => 'Polje :attribute mora biti datum jednak ili poslije :date.',
    'alpha' => 'Polje :attribute smije sadržati samo slova.',
    'alpha_dash' => 'Polje :attribute smije sadržati samo slova, brojeve, crtice i donje crte.',
    'alpha_num' => 'Polje :attribute smije sadržati samo slova i brojeve.',
    'array' => 'Polje :attribute mora biti niz.',
    'before' => 'Polje :attribute mora biti datum prije :date.',
    'before_or_equal' => 'Polje :attribute mora biti datum jednak ili prije :date.',
    'between' => [
        'numeric' => 'Polje :attribute mora biti između :min i :max.',
        'file' => 'Datoteka :attribute mora imati između :min i :max kilobajta.',
        'string' => 'Polje :attribute mora imati između :min i :max znakova.',
        'array' => 'Polje :attribute mora imati između :min i :max stavki.',
    ],
    'boolean' => 'Polje :attribute mora biti tačno ili netačno.',
    'confirmed' => 'Potvrda polja :attribute se ne poklapa.',
    'date' => 'Polje :attribute nije ispravan datum.',
    'date_equals' => 'Polje :attribute mora biti datum jednak :date.',
    'date_format' => 'Polje :attribute ne odgovara formatu :format.',
    'different' => 'Polja :attribute i :other moraju biti različita.',
    'digits' => 'Polje :attribute mora imati :digits cifara.',
    'digits_between' => 'Polje :attribute mora imati između :min i :max cifara.',
    'dimensions' => 'Slika :attribute nema dozvoljene dimenzije.',
    'distinct' => 'Polje :attribute ima vrijednost koja se ponavlja.',
    'email' => 'Polje :attribute mora biti ispravna adresa e-pošte.',
    'ends_with' => 'Polje :attribute mora se završavati jednim od sljedećih: :values.',
    'exists' => 'Izabrana vrijednost polja :attribute nije ispravna.',
    'file' => 'Polje :attribute mora biti datoteka.',
    'filled' => 'Polje :attribute mora imati vrijednost.',
    'gt' => [
        'numeric' => 'Polje :attribute mora biti veće od :value.',
        'file' => 'Datoteka :attribute mora biti veća od :value kilobajta.',
        'string' => 'Polje :attribute mora imati više od :value znakova.',
        'array' => 'Polje :attribute mora imati više od :value stavki.',
    ],
    'gte' => [
        'numeric' => 'Polje :attribute mora biti veće ili jednako :value.',
        'file' => 'Datoteka :attribute mora imati najmanje :value kilobajta.',
        'string' => 'Polje :attribute mora imati najmanje :value znakova.',
        'array' => 'Polje :attribute mora imati :value stavki ili više.',
    ],
    'image' => 'Polje :attribute mora biti slika.',
    'in' => 'Izabrana vrijednost polja :attribute nije ispravna.',
    'in_array' => 'Polje :attribute ne postoji u :other.',
    'integer' => 'Polje :attribute mora biti cijeli broj.',
    'ip' => 'Polje :attribute mora biti ispravna IP adresa.',
    'ipv4' => 'Polje :attribute mora biti ispravna IPv4 adresa.',
    'ipv6' => 'Polje :attribute mora biti ispravna IPv6 adresa.',
    'json' => 'Polje :attribute mora biti ispravan JSON tekst.',
    'lt' => [
        'numeric' => 'Polje :attribute mora biti manje od :value.',
        'file' => 'Datoteka :attribute mora biti manja od :value kilobajta.',
        'string' => 'Polje :attribute mora imati manje od :value znakova.',
        'array' => 'Polje :attribute mora imati manje od :value stavki.',
    ],
    'lte' => [
        'numeric' => 'Polje :attribute mora biti manje ili jednako :value.',
        'file' => 'Datoteka :attribute smije imati najviše :value kilobajta.',
        'string' => 'Polje :attribute smije imati najviše :value znakova.',
        'array' => 'Polje :attribute ne smije imati više od :value stavki.',
    ],
    'max' => [
        'numeric' => 'Polje :attribute ne smije biti veće od :max.',
        'file' => 'Datoteka :attribute ne smije biti veća od :max kilobajta.',
        'string' => 'Polje :attribute ne smije imati više od :max znakova.',
        'array' => 'Polje :attribute ne smije imati više od :max stavki.',
    ],
    'mimes' => 'Polje :attribute mora biti datoteka tipa: :values.',
    'mimetypes' => 'Polje :attribute mora biti datoteka tipa: :values.',
    'min' => [
        'numeric' => 'Polje :attribute mora biti najmanje :min.',
        'file' => 'Datoteka :attribute mora imati najmanje :min kilobajta.',
        'string' => 'Polje :attribute mora imati najmanje :min znakova.',
        'array' => 'Polje :attribute mora imati najmanje :min stavki.',
    ],
    'not_in' => 'Izabrana vrijednost polja :attribute nije ispravna.',
    'not_regex' => 'Format polja :attribute nije ispravan.',
    'numeric' => 'Polje :attribute mora biti broj.',
    'password' => 'Lozinka nije tačna.',
    'present' => 'Polje :attribute mora postojati.',
    'regex' => 'Format polja :attribute nije ispravan.',
    'required' => 'Polje :attribute je obavezno.',
    'required_if' => 'Polje :attribute je obavezno kada je :other :value.',
    'required_unless' => 'Polje :attribute je obavezno osim ako je :other u :values.',
    'required_with' => 'Polje :attribute je obavezno kada postoji :values.',
    'required_with_all' => 'Polje :attribute je obavezno kada postoje :values.',
    'required_without' => 'Polje :attribute je obavezno kada ne postoji :values.',
    'required_without_all' => 'Polje :attribute je obavezno kada ne postoji nijedno od: :values.',
    'same' => 'Polja :attribute i :other moraju biti ista.',
    'size' => [
        'numeric' => 'Polje :attribute mora biti :size.',
        'file' => 'Datoteka :attribute mora imati :size kilobajta.',
        'string' => 'Polje :attribute mora imati :size znakova.',
        'array' => 'Polje :attribute mora sadržati :size stavki.',
    ],
    'starts_with' => 'Polje :attribute mora počinjati jednim od sljedećih: :values.',
    'string' => 'Polje :attribute mora biti tekst.',
    'timezone' => 'Polje :attribute mora biti ispravna vremenska zona.',
    'unique' => 'Vrijednost polja :attribute je već zauzeta.',
    'uploaded' => 'Otpremanje datoteke :attribute nije uspjelo.',
    'url' => 'Format polja :attribute nije ispravan.',
    'uuid' => 'Polje :attribute mora biti ispravan UUID.',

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
            'max' => 'Naslov sekcije ne smije imati više od :max znakova.',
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
        'email' => 'e-pošta',
        'password' => 'lozinka',
        'password_confirmation' => 'potvrda lozinke',
        'first_name' => 'ime',
        'last_name' => 'prezime',
        'name' => 'naziv',
        'date' => 'datum',
        'phone' => 'telefon',
        'message' => 'poruka',
        'subject' => 'predmet',
        'file' => 'datoteka',
        'image' => 'slika',
        'from_date' => 'od datuma',
        'to_date' => 'do datuma',
        'location' => 'lokacija',
        'professor' => 'nastavnik',
    ],
];
