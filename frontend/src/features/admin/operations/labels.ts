import { billingMessages } from '../billing/messages'
const arabic: Record<string, string> = {
  recipient_id: 'معرّف المستلم', actor_id: 'معرّف المسؤول التاريخي', admin_id: 'معرّف المسؤول', read_at: 'وقت القراءة', read: 'مقروء', unread: 'غير مقروء', read_state: 'حالة القراءة',
  audience: 'الجمهور', regular_users: 'المستخدمون المؤهلون', adult_users: 'البالغون المؤهلون', creators: 'صنّاع المحتوى', premium_subscribers: 'مشتركو بريميوم',
  pending: 'في قائمة الانتظار', processing: 'قيد المعالجة', completed: 'مكتمل', cancelled: 'ملغى', failed: 'فشل', delivered: 'مخزّن في قاعدة البيانات', skipped: 'متجاوز', processed: 'تمت معالجته', preview_count_at_creation: 'عدد الجمهور عند الإنشاء',
  retained_records: 'السجلات المحفوظة', read_records: 'المقروءة', unread_records: 'غير المقروءة', broadcast_records: 'إشعارات البث', created_today: 'أنشئت اليوم',
  schedule_type: 'نوع الجدولة', due: 'مستحق', upcoming: 'قادم', recorded_sent: 'توقيت إرسال مسجّل', next_run_at: 'موعد التنفيذ التالي', last_sent_at: 'آخر تنفيذ مسجّل', daily: 'يومي', weekly: 'أسبوعي', monthly: 'شهري', custom: 'مخصص',
  action: 'الإجراء المسجّل', category: 'الفئة', target_type: 'نوع المورد', target_id: 'معرّف المورد', request_id: 'معرّف الارتباط', occurred_at: 'وقت الحدث', event_type: 'نوع الحدث',
  total_recorded: 'إجمالي الأحداث المسجّلة', recorded_authentication_failures: 'إخفاقات مصادقة مسجّلة', administrative_events: 'أحداث إدارية', account_security_changes: 'تغييرات أمان الحساب', recorded_audit_logs: 'سجلات تدقيق محفوظة', recorded_security_events: 'أحداث أمان محفوظة',
  admin_totp_required: 'المصادقة الثنائية إلزامية', csrf_required: 'حماية CSRF إلزامية', reauthentication_single_use: 'إعادة التحقق أحادية الاستخدام', session_idle_minutes: 'مهلة الخمول بالدقائق', reauthentication_window_seconds: 'مدة إعادة التحقق بالثواني', retention_policy: 'سياسة الاحتفاظ', not_configured_for_admin_editing: 'غير متاحة للتحرير الإداري',
  revision: 'المراجعة', group: 'المجموعة', effective_value: 'القيمة الفعلية', persisted_value: 'القيمة المحفوظة', persisted_state: 'حالة القيمة المحفوظة', editable: 'قابل للتعديل', valid: 'صالح', invalid: 'غير صالح', missing: 'غير محفوظ', previous_value: 'القيمة السابقة', value: 'القيمة', key: 'المفتاح', localization: 'اللغة والمنطقة', commerce: 'التجارة',
  settings: 'الإعدادات', history: 'السجل', status: 'الحالة', admin_api: 'واجهة الإدارة', database: 'قاعدة البيانات', mode: 'وضع قائمة الانتظار', worker_status: 'حالة العامل', responding: 'تستجيب', verified: 'تم التحقق', synchronous: 'متزامن', reporting_timezone: 'المنطقة الزمنية للتقارير', real_payments: 'المدفوعات الحقيقية', external_ai_execution: 'تنفيذ الذكاء الاصطناعي الخارجي', messaging_runtime: 'تشغيل المراسلة', implemented: 'منفذ', enabled: 'مفعّل', supported_languages: 'اللغات المدعومة',
  system_broadcast: 'بث النظام', account_moderation: 'إشراف الحساب', appeal_workflow: 'سير الاستئناف', creator_management: 'إدارة صنّاع المحتوى', marketplace: 'السوق', report_workflow: 'سير البلاغ', subscription_management: 'إدارة الاشتراك', unavailable_actor: 'المسؤول التاريخي غير متاح',
}
export function operationLabel(language: string, key: string): string {
  const m = billingMessages(language)
  const english: Record<string, string> = { history: 'History', settings: 'Settings', type: 'Notification type', unavailable_actor: 'Historical actor unavailable', read: 'Read state', unread: 'Unread', completed_at: 'Completed at' }
  return (language === 'ar' ? arabic[key] : english[key]) ?? m[key] ?? key.replaceAll('_', ' ')
}
