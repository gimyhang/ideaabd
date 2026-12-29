@if(session('warning'))<div class="alert alert-warning" role="status">{{ session('warning') }}</div>@endif
{{-- What went wrong in the form. The layout itself shows the success and error messages. --}}
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
