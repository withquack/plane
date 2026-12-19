{{-- A press after the page sat open too long, its session ended, such as Log out. Pelican has no page for it. --}}
@props([
    'code' => '419',
    'title' => 'Page expired',
    'subtitle' => '',
])

@extends('errors::layout')
