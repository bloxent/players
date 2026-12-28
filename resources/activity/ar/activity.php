<?php

$done = [
    'message' => 'أرسل رسالة إلى :name',
    'kick' => 'طرد :name',
    'ban' => 'حظر :name',
    'unban' => 'رفع الحظر عن :name',
    'allow' => 'أضاف :name إلى القائمة البيضاء',
    'disallow' => 'أزال :name من القائمة البيضاء',
    'whitelist-on' => 'فعّل القائمة البيضاء',
    'whitelist-off' => 'عطّل القائمة البيضاء',
    'op' => 'عيّن :name مشغّلًا',
    'deop' => 'سحب صلاحيات المشغّل من :name',
    'mode' => 'غيّر طور لعب :name إلى :mode',
    'to' => 'نقل :name إلى :other',
    'spawn' => 'نقل :name إلى نقطة البداية',
    'heal' => 'شفى :name',
    'feed' => 'أطعم :name',
    'give' => 'أعطى :name العدد :count من :item',
    'clear' => 'أفرغ حقيبة :name',
    'ban-until' => 'حظر :name حتى :until',
    'lifted' => 'رفع الحظر عن :name بعد انتهاء مدته',
    'say' => 'أُرسلت رسالة إلى الجميع: :text',
    'note' => 'كُتبت ملاحظة عن :name',
    'note-gone' => 'حُذفت ملاحظة عن :name',
    'place' => 'نقل :name إلى :place',
    'damage' => 'آذى :name بمقدار :amount',
    'starve' => 'جوّع :name',
    'kill' => 'قتل :name',
    'xp' => 'غيّر خبرة :name بمقدار :amount :unit',
    'protect-on' => 'جعل إيذاء :name غير ممكن',
    'protect-off' => 'جعل إيذاء :name ممكنًا من جديد',
    'fly-on' => 'سمح لـ :name بالطيران',
    'fly-off' => 'لم يعد يسمح لـ :name بالطيران',
    'save' => 'حفظ العوالم',
    'take' => 'أخذ :count من :item من :name',
    'amount' => 'غيّر عدد :item لدى :name إلى :count',
    'put' => 'وضع :count من :item في حقيبة :name',
    'move' => 'نقل :item في حقيبة :name',
    'effect' => 'أعطى :name التأثير :effect',
    'cure' => 'أزال التأثير :effect عن :name',
    'cure-all' => 'أزال كل التأثيرات عن :name',
    'grant' => 'أعطى :name التقدم :advancement',
    'grant-all' => 'أعطى :name كل التقدمات',
    'revoke' => 'سحب التقدم :advancement من :name',
    'revoke-all' => 'سحب كل التقدمات من :name',
    'ban-ip' => 'حظر العنوان :ip',
    'ban-ip-until' => 'حظر العنوان :ip حتى :until',
    'ban-ip-of' => 'حظر عنوان :name',
    'ban-ip-of-until' => 'حظر عنوان :name حتى :until',
    'pardon-ip' => 'رفع الحظر عن العنوان :ip',
    'wipe' => 'مسح بيانات :name',
    'unwipe' => 'أعاد بيانات :name',
    'unkeep' => 'حذف نسخة محفوظة من بيانات :name',
];

// The same sentences for what nobody confirmed.
foreach ($done as $key => $text) {
    $done["$key-unsure"] = $text.' (لم يُجب الخادم)';
    $done["$key-meanwhile"] = $text.' (كان الخادم قيد التشغيل، فقد لا يُحتسب)';
}

return ['server' => ['players' => $done]];
