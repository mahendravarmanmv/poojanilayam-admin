{{-- The refund rule a pooja or priest booking was made under, for a cancellation the customer asked the team for. $ruleMode: its service_mode. --}}
<div class="form-text mt-2">
    @if (\App\Models\Booking::hasOnlineRefundRule($ruleMode))
        <strong>Refund if the customer cancels:</strong> 100% more than 24 hours before the start, nothing after that.
    @else
        <strong>Refund if the customer cancels (older rule, kept for this booking):</strong> 100% more than 72 hours before the start, 50% from 24 to 72 hours, nothing after that.
    @endif
    If we cancel, it is a full refund or a new date. Nothing is refunded automatically.
</div>
