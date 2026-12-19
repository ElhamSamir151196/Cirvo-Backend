<?php

// SMS texts. Keep them short: Arabic SMS segments are 70 characters, Latin 160.
return [
    'password_reset_code' => 'رمز Cirvo الخاص بك هو :code. صالح لمدة :minutes دقائق. لا تشاركه مع أحد.',
    'password_changed' => 'تم تغيير كلمة مرور Cirvo الخاصة بك. إذا لم تكن أنت، تواصل مع المسؤول.',
    'organization_approved' => 'تمت الموافقة على :name في Cirvo. يمكنك تسجيل الدخول الآن.',
    'organization_rejected' => 'لم تتم الموافقة على تسجيل :name في Cirvo. تواصل مع الدعم للتفاصيل.',
    'organization_suspended' => 'تم إيقاف :name على Cirvo. تواصل مع الدعم للتفاصيل.',
    'organization_reactivated' => 'تمت إعادة تفعيل :name على Cirvo. يمكنك تسجيل الدخول الآن.',
    'invitation' => ':inviter دعاك للانضمام إلى :organization على Cirvo بصفة :role. للقبول: :url',
    'passwordless_link' => 'رابط دخول لمرة واحدة إلى :organization (صالح :minutes دقيقة): :url',
    'roles' => ['admin' => 'مسؤول', 'mentor' => 'مرشد', 'student' => 'طالب'],
];
