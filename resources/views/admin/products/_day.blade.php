{{-- a date typed as day/month/year, or picked from a calendar --}}
<div class="pf-day"><input type="text" name="{{ $name }}" id="{{ $id }}" value="{{ $value }}" class="form-control" placeholder="দিন/মাস/বছর" maxlength="20" autocomplete="off"><button type="button" data-pick="{{ $id }}" aria-label="ক্যালেন্ডার থেকে বাছুন">বাছুন</button><input type="date" tabindex="-1" aria-hidden="true"></div>
