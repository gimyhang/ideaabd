@section('admin_html_class', 'acc-ui')
<link rel="stylesheet" href="{{ asset('css/accounting-modern.css') }}?v={{ @filemtime(public_path('css/accounting-modern.css')) ?: 1 }}">
<script src="{{ asset('js/accounting-ui.js') }}?v={{ @filemtime(public_path('js/accounting-ui.js')) ?: 1 }}" defer></script>
