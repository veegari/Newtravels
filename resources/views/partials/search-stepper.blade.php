<div class="ts-step" data-step="{{ $name }}" data-min="{{ $min }}" data-max="{{ $max }}">
    <span>{{ $label }}</span>
    <button type="button" data-delta="-1" aria-label="Fewer {{ strtolower($label) }}">&minus;</button>
    <output aria-live="polite">{{ $value }}</output>
    <button type="button" data-delta="1" aria-label="More {{ strtolower($label) }}">+</button>
    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
</div>
