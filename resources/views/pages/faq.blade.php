@extends('layouts.app')

@section('title', __('messages.faqs'))
@section('meta_description', 'Frequently asked questions about ordering, cash on delivery, shipping times, and returns at ' . ($settings['site_name'] ?? 'Nawarika') . '.')

@push('scripts')
@php
    $faqSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => [
            [
                '@type' => 'Question',
                'name' => __('messages.faq_q1'),
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => __('messages.faq_a1_prefix') . ' ' . __('messages.track_order') . ' ' . __('messages.faq_a1_suffix')],
            ],
            [
                '@type' => 'Question',
                'name' => __('messages.faq_q2'),
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => __('messages.faq_a2')],
            ],
            [
                '@type' => 'Question',
                'name' => __('messages.faq_q3'),
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => __('messages.faq_a3')],
            ],
            [
                '@type' => 'Question',
                'name' => __('messages.faq_q4'),
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => __('messages.faq_a4')],
            ],
        ],
    ];
@endphp
<script type="application/ld+json">{!! json_encode($faqSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush

@section('content')
<div class="container" style="max-width: 800px; padding: 60px 20px;">
    <h1 style="text-align: center; margin-bottom: 40px; font-size: 2.5rem; color: var(--text-primary);">{{ __('messages.faq_heading') }}</h1>
    
    <div style="display: flex; flex-direction: column; gap: 16px;">
        <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 12px; padding: 24px;">
            <h4 style="margin-bottom: 12px; color: var(--text-primary);">{{ __('messages.faq_q1') }}</h4>
            <p style="color: var(--text-secondary); line-height: 1.6; margin: 0;">
                {{ __('messages.faq_a1_prefix') }} <a href="{{ route('order.track.page') }}" style="color: var(--accent-primary);">{{ __('messages.track_order') }}</a> {{ __('messages.faq_a1_suffix') }}
            </p>
        </div>

        <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 12px; padding: 24px;">
            <h4 style="margin-bottom: 12px; color: var(--text-primary);">{{ __('messages.faq_q2') }}</h4>
            <p style="color: var(--text-secondary); line-height: 1.6; margin: 0;">
                {{ __('messages.faq_a2') }}
            </p>
        </div>

        <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 12px; padding: 24px;">
            <h4 style="margin-bottom: 12px; color: var(--text-primary);">{{ __('messages.faq_q3') }}</h4>
            <p style="color: var(--text-secondary); line-height: 1.6; margin: 0;">
                {{ __('messages.faq_a3') }}
            </p>
        </div>

        <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 12px; padding: 24px;">
            <h4 style="margin-bottom: 12px; color: var(--text-primary);">{{ __('messages.faq_q4') }}</h4>
            <p style="color: var(--text-secondary); line-height: 1.6; margin: 0;">
                {{ __('messages.faq_a4') }}
            </p>
        </div>
    </div>
</div>
@endsection
