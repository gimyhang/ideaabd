{{-- Books and copies for a form. $id: html id --}}
<div id="{{ $id }}">
    @foreach(old('items', [[]]) as $i)
        <div class="sb-book-line" data-line>
            <div><input type="hidden" name="items[{{ $loop->index }}][book_id]" value="{{ $i['book_id'] ?? '' }}">
                <input type="text" name="items[{{ $loop->index }}][title]" value="{{ $i['title'] ?? '' }}" class="form-control form-control-sm" placeholder="বইয়ের নাম লিখে বেছে নিন" aria-label="বই" data-book-pick="{{ route('subadmin.books.search') }}"></div>
            <input type="number" name="items[{{ $loop->index }}][qty]" value="{{ $i['qty'] ?? '' }}" min="1" class="form-control form-control-sm" placeholder="কপি" aria-label="কপি" inputmode="numeric">
        </div>
    @endforeach
</div>
<button type="button" class="btn btn-sm btn-link px-0" data-more-lines="#{{ $id }}">আরেকটি বই</button>
