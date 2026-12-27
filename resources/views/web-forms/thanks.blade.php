@extends('web-forms.layout')
@section('title', 'Terkirim · '.$form->workspace->name)

@section('content')
    <h1>Terkirim</h1>
    <p class="text" style="margin: 0">{{ $form->thanks }}</p>
@endsection
