<?php

namespace Database\Seeders\Demo;

final class Persona
{
    public static function topic(int $index): array
    {
        return [
            ['programming', '90 Days of Learning React', '٩٠ يوماً لتعلم React', 'Build and explain one component', 'أبني مكوناً صغيراً وأراجع طريقة عمله'],
            ['education', 'Preparing for University Exams', 'الاستعداد للامتحانات الجامعية', 'Review one exam topic', 'أراجع موضوعاً وأحل أسئلة تدريبية'],
            ['fitness', '100 Days Fitness Journey', 'رحلة اللياقة في مئة يوم', 'Complete a balanced workout', 'أنهي تدريباً مناسباً وأسجل ما تعلمته'],
            ['art-creativity', 'Daily Drawing Practice', 'الرسم كل يوم', 'Draw a study from observation', 'أرسم دراسة قصيرة وأقارن التظليل'],
            ['health-wellness', 'Improving Sleep Habits', 'تحسين النوم وتقليل الهاتف', 'Keep an evening wind-down routine', 'أغلق الهاتف وأراجع روتين المساء'],
            ['languages', 'Learning English', 'رحلتي لتعلم الإنجليزية', 'Read and summarise a short text', 'أقرأ فقرة وأكتب ملخصاً بكلماتي'],
            ['career', 'Building a Portfolio', 'بناء معرض أعمال', 'Improve a portfolio case study', 'أحسن عرض مشروع وأشرح القرار الذي اتخذته'],
            ['reading', 'Reading 20 Pages Daily', 'قراءة عشرين صفحة يومياً', 'Read and annotate twenty pages', 'أقرأ عشرين صفحة وأسجل فكرة قابلة للتطبيق'],
        ][$index % 8];
    }
}
