{{-- In every form: the form key, and for the administrator whose page this is --}}
@csrf
@if(auth()->user()->isAdmin())<input type="hidden" name="seller_id" value="{{ $seller->id }}">@endif
