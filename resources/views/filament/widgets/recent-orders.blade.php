{{-- A jobb oldali sáv: széles képernyőn két sor magas, hogy a bal oldalon két doboz (következő túrák, előlegek) férjen mellé. --}}
<x-filament-widgets::widget class="fi-wi-table fz-oldalsav">
    <style>
        @media (min-width: 80rem) {
            .fz-oldalsav { grid-row: span 2 / span 2; }
        }
    </style>

    {{ $this->table ?? null }}
</x-filament-widgets::widget>
