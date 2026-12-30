<div class="pg-qr"><label class="op-label" for="q_{{ $gw }}">QR কোডের ছবি</label>
    <div>
        @if(! empty($g[$gw]['qr_code']))<img src="{{ \App\Support\SiteSetting::resolveImageUrl($g[$gw]['qr_code']) }}" alt="{{ $name }} QR" width="56" height="56">@endif
        <input type="file" id="q_{{ $gw }}" name="qr[{{ $gw }}]" class="form-control" accept="image/png,image/jpeg,image/webp">
    </div>
    @if(! empty($g[$gw]['qr_code']))<label class="form-check mt-1"><input type="checkbox" class="form-check-input" name="remove_qr[{{ $gw }}]" value="1"> <span class="form-check-label">ছবিটি সরান</span></label>@endif
</div>
