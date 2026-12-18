@php($totals = $report['totals'])
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<body style="font-family: Arial, sans-serif; color: #0f172a; background: #f8fafc; padding: 24px;">
    <div style="max-width: 560px; margin: 0 auto; background: #ffffff; border-radius: 12px; padding: 24px;">
        <h1 style="font-size: 20px; margin: 0 0 4px;">{{ $organizationName }}</h1>
        <p style="color: #64748b; margin: 0 0 20px;">{{ __('api.reports.mail_period', ['from' => $report['from'], 'to' => $report['to']]) }}</p>

        <table style="width: 100%; border-collapse: collapse; font-size: 14px;">
            <tr><td style="padding: 6px 0;">{{ __('api.reports.mail_attended') }}</td><td style="text-align: end;">{{ $totals['sessions_attended'] }} / {{ $totals['sessions_counted'] }}</td></tr>
            <tr><td style="padding: 6px 0;">{{ __('api.reports.mail_punctuality') }}</td><td style="text-align: end;">{{ $totals['punctuality_rate'] === null ? '—' : $totals['punctuality_rate'].'%' }}</td></tr>
            <tr><td style="padding: 6px 0;">{{ __('api.reports.mail_late') }}</td><td style="text-align: end;">{{ $totals['late'] }}</td></tr>
            <tr><td style="padding: 6px 0;">{{ __('api.reports.mail_absent') }}</td><td style="text-align: end;">{{ $totals['absent'] }}</td></tr>
            <tr><td style="padding: 6px 0;">{{ __('api.reports.mail_connected') }}</td><td style="text-align: end;">{{ intdiv($totals['connected_minutes'], 60) }}h / {{ intdiv($totals['scheduled_minutes'], 60) }}h</td></tr>
        </table>

        <p style="color: #64748b; font-size: 12px; margin-top: 20px;">{{ __('api.reports.mail_footer') }}</p>
    </div>
</body>
</html>
