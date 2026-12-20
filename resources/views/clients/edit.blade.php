@extends('layouts.dashboard')

@section('title', 'Editar cliente | MAXIMO WMS')
@section('topbar_title', 'Editar cliente')

@section('content')
    @include('clients._form')
    @include('clients._portal-pilot')
@endsection

