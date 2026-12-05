<input type="hidden" name="mode" value="{{ $filters['mode'] }}">
@if($filters['mode'] === 'single')
    <input type="hidden" name="date" value="{{ $filters['start'] }}">
@elseif($filters['mode'] === 'range')
    <input type="hidden" name="start" value="{{ $filters['start'] }}">
    <input type="hidden" name="end" value="{{ $filters['end'] }}">
@endif
<input type="hidden" name="pins" value="{{ $filters['pins'] }}">
@foreach($filters['machines'] ?? [] as $machine)
    <input type="hidden" name="machines[]" value="{{ $machine }}">
@endforeach
@foreach($filters['sources'] ?? [] as $sourceId)
    <input type="hidden" name="sources[]" value="{{ $sourceId }}">
@endforeach
