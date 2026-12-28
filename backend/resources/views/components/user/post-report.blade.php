@props(['action', 'comment' => null])
@php
    $ar = app()->isLocale('ar');
    $reasons = $ar ? ['رسائل مزعجة', 'مضايقة', 'خطاب كراهية', 'عنف', 'عري', 'احتيال', 'انتهاك الخصوصية', 'أخرى']
        : ['Spam', 'Harassment', 'Hate speech', 'Violence', 'Nudity', 'Scam', 'Privacy violation', 'Other'];
    $label = $comment ? ($ar ? 'الإبلاغ عن التعليق' : 'Report comment') : ($ar ? 'الإبلاغ عن المنشور' : 'Report post');
@endphp
<details class="post-report">
    <summary>{{ $label }}</summary>
    <form method="post" action="{{ $action }}" class="post-discussion-form">
        @csrf
        <label>{{ $ar ? 'السبب' : 'Reason' }}
            <select name="reason" required>
                <option value="">{{ $ar ? 'اختر السبب' : 'Choose a reason' }}</option>
                @foreach(\App\Models\Moderation\Report::REASONS as $code)
                    <option value="{{ $code }}">{{ $reasons[$loop->index] }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ $ar ? 'تفاصيل خاصة لفريق المراجعة (اختيارية)' : 'Private details for reviewers (optional)' }}
            <textarea name="description" dir="auto" maxlength="2000" rows="3"></textarea>
        </label>
        <button class="btn-tactile-white" type="submit">{{ $ar ? 'إرسال البلاغ' : 'Submit report' }}</button>
    </form>
</details>
