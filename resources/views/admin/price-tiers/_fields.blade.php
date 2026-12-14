@php $k = $t?->id ?? 'new'; @endphp
<div>
    <label class="form-label small mb-1" for="tn{{ $k }}">নাম</label>
    <input id="tn{{ $k }}" name="name" class="form-control form-control-sm" style="width: 220px" maxlength="120" required value="{{ $t?->name }}">
</div>
<div>
    <label class="form-label small mb-1" for="td{{ $k }}">ছাড় %</label>
    <input id="td{{ $k }}" name="discount_percent" type="number" step="0.01" min="0" max="100" class="form-control form-control-sm" style="width: 100px" required value="{{ $t?->discount_percent }}">
</div>
<div>
    <label class="form-label small mb-1" for="tq{{ $k }}">কমপক্ষে কপি</label>
    <input id="tq{{ $k }}" name="min_qty" type="number" min="0" class="form-control form-control-sm" style="width: 110px" value="{{ $t?->min_qty ?: '' }}" placeholder="শর্ত নেই">
</div>
<div class="flex-grow-1">
    <label class="form-label small mb-1" for="tt{{ $k }}">নোট</label>
    <input id="tt{{ $k }}" name="note" class="form-control form-control-sm" maxlength="255" value="{{ $t?->note }}">
</div>
<div class="form-check form-switch mb-1">
    <input type="hidden" name="is_active" value="0">
    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="ta{{ $k }}" @checked($t?->is_active ?? true)>
    <label class="form-check-label small" for="ta{{ $k }}">চালু</label>
</div>
