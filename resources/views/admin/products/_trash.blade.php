<form action="{{ route('admin.products.restore', $prod->id) }}" method="POST">@csrf<button class="btn btn-primary pr-act">ফিরিয়ে আনুন</button></form>
<form action="{{ route('admin.products.forever', $prod->id) }}" method="POST" data-confirm="পণ্যটি চিরতরে মুছবেন? আর ফেরানো যাবে না।">@csrf @method('DELETE')<button class="btn btn-outline-danger pr-act">চিরতরে মুছুন</button></form>
