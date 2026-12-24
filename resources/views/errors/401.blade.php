@extends('errors.layout')

@section('code', 'Error 401')
@section('title', 'Necesitas entrar con tu cuenta')
@section('message', 'Inicia sesión para ver esta página.')
@section('primary')
    <a class="button primary" href="{{ url('/login') }}">Entrar</a>
@endsection
