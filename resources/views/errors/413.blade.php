@extends('errors::minimal')

@section('title', 'Upload too large')
@section('code', '413')
@section('message', 'The total upload exceeds the server limit. Go back and use smaller images or upload fewer files at a time.')
