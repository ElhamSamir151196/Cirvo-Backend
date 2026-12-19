<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<body style="font-family: Arial, sans-serif; color: #0f172a; background: #f8fafc; padding: 24px;">
    <div style="max-width: 560px; margin: 0 auto; background: #ffffff; border-radius: 12px; padding: 24px;">
        <h1 style="font-size: 20px; margin: 0 0 16px;">{{ __('api.contact.mail_title') }}</h1>

        <table style="width: 100%; border-collapse: collapse; font-size: 14px;">
            <tr><td style="padding: 6px 0; color: #64748b;">{{ __('api.attributes.name') }}</td><td>{{ $contact->name }}</td></tr>
            <tr><td style="padding: 6px 0; color: #64748b;">{{ __('api.attributes.organization') }}</td><td>{{ $contact->organization ?? '—' }}</td></tr>
            <tr><td style="padding: 6px 0; color: #64748b;">{{ __('api.attributes.email') }}</td><td>{{ $contact->email }}</td></tr>
            <tr><td style="padding: 6px 0; color: #64748b;">{{ __('api.attributes.phone') }}</td><td>{{ $contact->phone ?? '—' }}</td></tr>
            <tr><td style="padding: 6px 0; color: #64748b;">{{ __('api.attributes.team_size') }}</td><td>{{ $contact->team_size->value }}</td></tr>
        </table>

        <p style="white-space: pre-line; margin-top: 20px; font-size: 14px;">{{ $contact->message }}</p>
    </div>
</body>
</html>
