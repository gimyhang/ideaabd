<select name="period" class="form-select" aria-label="সময়" data-sl-period>
    @foreach($periods as $k => $v)<option value="{{ $k }}" @selected($f['period'] === $k)>{{ $v }}</option>@endforeach
</select>
<span class="sl-dates" data-sl-dates @if($f['period'] !== 'custom') hidden @endif>
    <input type="date" name="date_from" class="form-control" value="{{ $f['from'] }}" aria-label="শুরুর তারিখ" @disabled($f['period'] !== 'custom')>
    <span>থেকে</span>
    <input type="date" name="date_to" class="form-control" value="{{ $f['to'] }}" aria-label="শেষ তারিখ" @disabled($f['period'] !== 'custom')>
</span>
@if($f['period'])<span class="sl-hint">{{ $periodText }}</span>@endif
