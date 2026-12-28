{{-- One line of the bill form. $i: index, $item: array --}}
<tr class="item-row">
    <td class="text-center text-muted fw-bold row-index">{{ is_int($i) ? $i + 1 : '' }}</td>
    <td class="sb-title">
        <div class="position-relative">
            <input type="hidden" name="items[{{ $i }}][book_id]" class="item-book-id" value="{{ $item['book_id'] ?? '' }}">
            <input type="text" name="items[{{ $i }}][title]" class="form-control form-control-sm item-title-input" value="{{ $item['title'] ?? '' }}"
                   placeholder="Search book title..." aria-label="Book" autocomplete="off" maxlength="500" required>
            <div class="dropdown-menu search-suggestions-menu w-100 shadow-lg p-1"></div>
        </div>
    </td>
    <td class="sb-author" data-label="Author"><input type="text" name="items[{{ $i }}][author]" class="form-control form-control-sm item-author-input" value="{{ $item['author'] ?? '' }}" placeholder="Author" aria-label="Author" maxlength="255"></td>
    <td data-label="Qty"><input type="number" name="items[{{ $i }}][qty]" class="form-control form-control-sm text-center item-qty-input fw-bold" value="{{ $item['qty'] ?? $item['quantity'] ?? 1 }}" min="1" step="1" inputmode="numeric" aria-label="Quantity" required oninput="recalc()"></td>
    <td data-label="Price ৳"><input type="number" step="0.01" name="items[{{ $i }}][price]" class="form-control form-control-sm text-end item-price-input fw-bold" value="{{ $item['price'] ?? 0 }}" min="0" inputmode="decimal" aria-label="Unit price" required oninput="recalc()"></td>
    <td data-label="Discount %"><input type="number" step="0.01" name="items[{{ $i }}][discount_pct]" class="form-control form-control-sm text-center item-disc-input" value="{{ $item['discount_pct'] ?? 0 }}" min="0" max="100" inputmode="decimal" aria-label="Discount percent" oninput="recalc()"></td>
    <td class="text-end fw-bold text-dark item-line-total">৳ 0.00</td>
    <td class="text-center sb-remove"><button type="button" class="btn btn-outline-danger btn-sm p-1 rounded-circle remove-row-btn" title="Remove" aria-label="Remove"><i class="fas fa-trash-alt fa-xs"></i></button></td>
</tr>
