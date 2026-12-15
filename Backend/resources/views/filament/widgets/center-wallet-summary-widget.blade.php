@php($wallet = $this->wallet())
<div class="fi-wi-widget">
    <a href="{{ $wallet['url'] }}" style="display:block;border-radius:16px;background:linear-gradient(135deg,#064e3b,#0f766e);padding:16px 20px;color:#fff;text-decoration:none;">
        <div style="font-size:13px;color:#d1fae5;">Center Wallet</div>
        <div style="margin-top:4px;font-size:28px;font-weight:700;">₹{{ number_format((float) ($wallet['current_balance'] ?? 0), 2) }}</div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:8px;margin-top:12px;font-size:13px;">
            <div><div style="color:#a7f3d0;">Credit</div><div>₹{{ number_format((float) ($wallet['total_credit'] ?? 0), 2) }}</div></div>
            <div><div style="color:#a7f3d0;">Debit</div><div>₹{{ number_format((float) ($wallet['total_debit'] ?? 0), 2) }}</div></div>
            <div><div style="color:#a7f3d0;">Pending</div><div>₹{{ number_format((float) ($wallet['pending_expenses'] ?? 0), 2) }}</div></div>
            <div><div style="color:#a7f3d0;">After pending</div><div>₹{{ number_format((float) ($wallet['available_balance'] ?? 0), 2) }}</div></div>
        </div>
    </a>
</div>
