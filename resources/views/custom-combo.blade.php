@extends('layouts.app')

@section('title', !empty($settings['custom_combo_section_title']) ? $settings['custom_combo_section_title'] : 'Customise Your Perfume Combo')
@section('meta_description', !empty($sharedComboData['meta_description']) ? $sharedComboData['meta_description'] : (!empty($settings['custom_combo_section_subtitle']) ? $settings['custom_combo_section_subtitle'] : 'Pick your bottle pack (12 pcs 5ml, 8 pcs 6ml, 4 pcs 15ml, 2 pcs 30ml) and choose your favourite perfumes.'))
@section('canonical', route('custom-combo.index'))

@push('scripts')
@php
    $comboBreadcrumbSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => route('home')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => !empty($settings['custom_combo_section_title']) ? $settings['custom_combo_section_title'] : 'Customise Your Perfume Combo', 'item' => route('custom-combo.index')],
        ],
    ];
@endphp
<script type="application/ld+json">{!! json_encode($comboBreadcrumbSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@if(!empty($comboEventId) && $comboPacks->count() > 0)
@php
    $firstComboPack = $comboPacks->first();
    $comboVcContents = $comboPacks->map(fn($p) => [
        'id' => 'combo_' . $p->id,
        'quantity' => 1,
        'item_price' => (float) $p->price,
    ])->values()->all();
@endphp
<script>
    if (typeof fbq === 'function') {
        fbq('track', 'ViewContent', {
            content_name: 'Customise Perfume Combo Builder',
            content_category: 'Custom Perfume Combo',
            content_ids: {!! json_encode(array_column($comboVcContents, 'id')) !!},
            contents: {!! json_encode($comboVcContents) !!},
            content_type: 'product',
            value: {{ (float) $firstComboPack->price }},
            currency: 'BDT'
        }, { eventID: '{{ $comboEventId }}' });
    }
</script>
@endif
@endpush

@section('content')
@php
    $comboEnabled = ($settings['custom_combo_enabled'] ?? '1') === '1';
@endphp

<div class="custom-combo-page-header" style="background: var(--bg-secondary); border-bottom: 1px solid var(--border-color); padding: 18px 0;">
    <div class="container">
        <nav class="cyber-breadcrumb" aria-label="breadcrumb" style="margin-bottom: 0;">
            <a href="{{ route('home') }}">{{ __('messages.home') }}</a>
            <span class="separator">/</span>
            <span class="current">{{ app()->getLocale() === 'bn' ? __('messages.customise_combo_title') : (!empty($settings['custom_combo_section_title']) ? $settings['custom_combo_section_title'] : __('messages.customise_combo')) }}</span>
        </nav>
    </div>
</div>

@if($comboEnabled && ($comboPacks->count() > 0) && ($comboPerfumes->count() > 0))
    @include('partials.custom_combo_section')
@else
    <section class="section">
        <div class="container" style="text-align: center; padding: 60px 20px;">
            <div style="font-size: 3rem; margin-bottom: 12px;">🧪</div>
            <h2 style="margin-bottom: 8px;">{{ __('messages.custom_combo_builder') }}</h2>
            <p style="color: var(--text-secondary); margin-bottom: 24px;">{{ __('messages.custom_combo_unavailable') }}</p>
            <a href="{{ route('shop') }}" class="btn btn-primary">{{ __('messages.explore_shop') }}</a>
        </div>
    </section>
@endif
@endsection
