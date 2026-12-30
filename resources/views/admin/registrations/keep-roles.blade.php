@if (!empty($held))
    <label class="form-check small mt-2">
        <input type="checkbox" class="form-check-input" name="keep_roles" value="1" checked>
        আগের {{ implode(', ', $held) }} ড্যাশবোর্ডও চালু থাকবে
    </label>
@endif
