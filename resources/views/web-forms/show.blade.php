@extends('web-forms.layout')
@section('title', $form->title.' · '.$form->workspace->name)

@section('content')
    @unless ($isEmbedded)<p class="from">{{ $form->workspace->name }}</p>@endunless
    <h1>{{ $form->title }}</h1>
    @if ($form->intro)<p class="text">{{ $form->intro }}</p>@endif
    @if ($problem)<p class="problem" role="alert">{{ $problem }}</p>@endif

    <form method="post" action="{{ $action }}" novalidate onsubmit="this.querySelector('button').disabled = true">
        <input type="hidden" name="started" value="{{ $started }}">
        <div class="trap" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

        @foreach ($inputs as $input)
            @php
                ['key' => $key, 'type' => $type] = $input;
                $error = $errors[$key] ?? null;
                $attributes = new Illuminate\View\ComponentAttributeBag(array_filter([
                    'id' => $key,
                    'name' => $key,
                    'required' => $input['required'],
                    'aria-invalid' => $error ? 'true' : null,
                    'aria-describedby' => $error ? "{$key}-error" : null,
                    'autocomplete' => ['name' => 'name', 'phone' => 'tel', 'email' => 'email', 'company' => 'organization', 'job_title' => 'organization-title'][$key] ?? null,
                ]));
            @endphp
            <div class="field">
                <label for="{{ $key }}">{{ $input['label'] }}@unless ($input['required']) <span>(boleh kosong)</span>@endunless</label>
                @if ($type === 'textarea')
                    <textarea rows="4" maxlength="2000" {{ $attributes }}>{{ $values[$key] ?? '' }}</textarea>
                @elseif ($type === 'select')
                    <select {{ $attributes }}>
                        <option value="">Pilih</option>
                        @foreach ($input['choices'] as $value => $label)
                            <option value="{{ $value }}" @selected(($values[$key] ?? null) === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                @else
                    <input type="{{ $type === 'number' ? 'text' : $type }}" @if ($type === 'number') inputmode="decimal" @endif value="{{ $values[$key] ?? '' }}" maxlength="255" {{ $attributes }}>
                @endif
                @if ($error)<p class="error" id="{{ $key }}-error">{{ $error }}</p>@endif
            </div>
        @endforeach

        <button type="submit" style="background: {{ $form->color }}; color: {{ $form->buttonTextColor() }}">{{ $form->button }}</button>
        @if ($form->note)<p class="note">{{ $form->note }}</p>@endif
    </form>
    <script>
        // Tombol kembali di browser menampilkan halaman lama dengan tombol yang masih mati.
        addEventListener('pageshow', () => document.querySelector('form button').disabled = false);
        document.querySelector('[aria-invalid=true]')?.focus();
    </script>
@endsection
