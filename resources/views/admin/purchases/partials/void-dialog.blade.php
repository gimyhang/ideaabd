{{-- Removing a payment: asks why --}}
<div class="modal fade" id="slVoid" tabindex="-1" aria-labelledby="slVoidTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><form method="POST" class="modal-content sl-modal">
        @csrf @method('DELETE')
        <div class="modal-header"><h2 class="modal-title" id="slVoidTitle">পরিশোধ মুছবেন?</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
        <div class="modal-body">
            <p data-sl-what></p>
            <label class="form-label" for="slReason">কেন মুছছেন</label>
            <input type="text" id="slReason" name="reason" class="form-control" required minlength="3" maxlength="250">
            <p class="sl-hint">টাকা আবার বাকিতে যোগ হবে। কে ও কেন মুছল, তা লেখা থাকবে।</p>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button><button type="submit" class="btn btn-danger">মুছুন</button></div>
    </form></div>
</div>
