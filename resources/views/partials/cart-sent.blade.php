{{-- What was in the cart has become an order (CartController::order says so once): empty the cart of this browser. --}}
@if(session()->pull('cart_sent'))
<script>
    try { localStorage.removeItem('idea_cart'); } catch (e) { /* storage blocked */ }
    document.addEventListener('DOMContentLoaded', function () { if (window.updateHeaderCartBadge) window.updateHeaderCartBadge(); });
</script>
@endif
