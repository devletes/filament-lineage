@php
    $employee = $getRecord();
@endphp

<div class="fi-lineage-avatar">
    @if (filled($employee->photo))
        <x-filament::avatar :src="$employee->photo" :alt="$employee->name" size="lg" />
    @else
        <div class="fi-lineage-avatar-fallback" aria-hidden="true">{{ $employee->initials() }}</div>
    @endif
</div>
