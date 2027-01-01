{{-- The target of everybody at the stall together. $team: FairTeam::forPage() --}}
@php use App\Support\Bn; $bd = fn ($d) => preg_replace('/\s+\S+$/u', '', Bn::date($d)); @endphp
<div class="sd-team">
    <div class="sd-team-line"><b>সবার মিলে টার্গেট ৳{{ Bn::num($team['target']) }}</b><b>{{ Bn::num($team['progress']) }}%</b></div>
    <div class="s3d-progress" role="progressbar" aria-valuenow="{{ $team['progress'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="সবার মিলে টার্গেটের অগ্রগতি"><i style="width: {{ $team['progress'] }}%"></i></div>
    <div class="sd-team-line small"><span>সবার বিক্রি ৳{{ Bn::num($team['sales']) }} · আপনার ৳{{ Bn::num($team['own']) }}</span>
        <span>@if($team['reached'])টার্গেট পূরণ হয়েছে @elseif($team['days'])বাকি ৳{{ Bn::num($team['left']) }}, দিনে গড়ে ৳{{ Bn::num($team['a_day']) }} @else বাকি ছিল ৳{{ Bn::num($team['left']) }} @endif</span></div>
    <small class="text-muted">@if($team['rank'])বিক্রিতে আপনি {{ Bn::num($team['rank']) }} নম্বরে · @endif{{ $team['name'] }}, {{ $bd($team['from']) }} – {{ $bd($team['to']) }}</small>
</div>
