@push('js')
    <script src="{{ asset('components/ckeditor4/ckeditor.js') }}"></script>
    <script src="{{ asset('components/ckeditor4/config-full.js') }}"></script>
@endpush

@component('core::admin._buttons-form', ['model' => $model])
@endcomponent

{!! BootForm::hidden('id') !!}

<file-manager related-table="{{ $model->getTable() }}" :related-id="{{ $model->id ?? 0 }}"></file-manager>
<file-field type="image" field="image_id" :init-file="{{ $model->image ?? 'null' }}"></file-field>
<files-field :init-files="{{ $model->files }}"></files-field>

{!! BootForm::select(__('Announcement categories'), 'announcement_category_id', $categories, null, ['class' => 'form-control'])->addClass('custom-select') !!}


@include('core::form._title-and-slug')
<div class="row">
    <div class="col-sm-6">
        <div class="form-group">
            {!! TranslatableBootForm::hidden('status')->value(0) !!}
            {!! TranslatableBootForm::checkbox(__('Published'), 'status') !!}
        </div>
    </div>
    <div class="col-sm-6">
        <div class="form-group">
            {!! TranslatableBootForm::hidden('highlight')->value(0) !!}
            {!! TranslatableBootForm::checkbox(__('Highlight'), 'highlight') !!}
        </div>
    </div>
</div>

@php
    // After a failed save: what the user entered; otherwise the stored values.
    $programs = (array) (session()->hasOldInput() ? old('program') : $model->program);
    $year = session()->hasOldInput() ? old('year') : $model->year;
@endphp
<div class="row">
    <div class="col-sm-6">
        <div class="form-group">
            <label>{{ __('Izaberi program') }}</label>
            {{-- Always sent, so unticking every box clears the program. --}}
            <input type="hidden" name="program" value="">
            @foreach (['0' => 'fine-arts', '1' => 'music-art', '2' => 'dramatic-arts'] as $value => $label)
                <div class="form-check">
                    <input class="form-check-input @error('program') is-invalid @enderror" type="checkbox" name="program[]" id="program_{{ $value }}" value="{{ $value }}" @if (in_array($value, $programs)) checked @endif>
                    <label class="form-check-label" for="program_{{ $value }}">{{ __($label) }}</label>
                </div>
            @endforeach
            @error('program')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>
    </div>
    <div class="col-sm-6">
        <div class="form-group">
            <label>{{ __('Izaberi godinu') }}</label>
            {{-- No default: a new announcement has no year selected. --}}
            @foreach (['1' => 'I godina', '2' => 'II godina', '3' => 'III godina', '4' => 'IV godina', '5' => 'Master studiji', '6' => 'Doktorski studiji'] as $value => $label)
                <div class="form-check">
                    <input class="form-check-input @error('year') is-invalid @enderror" type="radio" name="year" id="year_{{ $value }}" value="{{ $value }}" @if ((string) $year === (string) $value) checked @endif>
                    <label class="form-check-label" for="year_{{ $value }}">{{ __($label) }}</label>
                </div>
            @endforeach
            @error('year')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>
    </div>
</div>

{!! BootForm::text(__('Tags'), 'tags')->value(old('tags') ? : implode(',', $model->tags->pluck('tag')->all())) !!}


<div class="row">
    <div class="col-sm-6">
        {!! BootForm::dateTimeLocal(__('Publication date'), 'date')->value(old('date') ? : $model->present()->dateTimeOrNow('date'))->addClass('datetimepicker') !!}
    </div>
    <div class="col-sm-6">
        {{-- No default: empty for a new announcement, the stored value on edit. --}}
        {!! BootForm::dateTimeLocal(__('Expiry date'), 'expiry')->value(session()->hasOldInput() ? old('expiry') : $model->expiry?->format('Y-m-d\TH:i'))->addClass('datetimepicker') !!}
    </div>
</div>
{!! TranslatableBootForm::textarea(__('Summary'), 'summary')->rows(4) !!}
{!! TranslatableBootForm::textarea(__('Body'), 'body')->addClass('ckeditor-full') !!}
