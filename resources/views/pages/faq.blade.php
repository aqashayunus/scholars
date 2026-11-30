<x-app-layout>
    <x-slot name="title">FAQ</x-slot>
    <section class="bg-gradient-to-br from-primary-950 via-primary-900 to-navy text-white py-20 text-center relative overflow-hidden">
        <div class="absolute -bottom-1 left-0 right-0 overflow-hidden leading-none pointer-events-none z-10">
            <svg viewBox="0 0 1440 48" fill="none" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg" class="w-full h-10 block">
                <path d="M0,20 Q720,48 1440,20 L1440,48 L0,48 Z" fill="#ffffff"/>
            </svg>
        </div>
        <div class="relative max-w-3xl mx-auto px-4">
            <h1 class="font-heading font-bold text-4xl md:text-5xl text-white mb-4">Frequently Asked Questions</h1>
            <p class="text-white/80 text-lg">Everything you need to know about Olympian Scholars.</p>
        </div>
    </section>
    <section class="py-20 bg-white">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8" x-data="{ open: null }">
            @php
                $faqs = [
                    ['q'=>'How do online classes work?','a'=>'Classes are live and online on Google Meet, in small groups. Students log in to the student portal and press Join when the class opens (15 minutes before it starts), ask questions in real time, and can watch the recording afterwards.'],
                    ['q'=>'What subjects are available?','a'=>'Primary (Year 4–6): Bahasa Melayu, English, Mathematics and Science. Lower and Upper Secondary (Form 1–5): Bahasa Melayu, English, Mathematics, Science and History. Lessons follow the Malaysian KSSR and KSSM syllabus.'],
                    ['q'=>'How much does it cost?','a'=>(function () { $c = config('pricing'); $pk = collect($c['packages'])->map(fn ($x) => $x['name'].' '.$c['currency'].$x['standard'])->join(', '); $ps = collect($c['per_subject'])->map(fn ($x) => $c['currency'].$x['price'])->join(' / '); return 'Monthly packages with all core subjects: '.$pk.' per month. Or pay per subject: '.$ps.' per subject per month (Primary / Lower Secondary / Upper Secondary). Early bird families get '.$c['currency'].$c['early_bird_discount'].' off the first month and free registration. See the Pricing page for details.'; })()],
                    ['q'=>'Is there a free trial?','a'=>'Yes. Your first 1-hour class is free, with no commitment. Register as a student or parent and we will arrange the trial class with you.'],
                    ['q'=>'Can parents monitor their child\'s progress?','a'=>'Yes. Parents get their own portal, linked to their child, showing the timetable, attendance, tasks and marks, progress and invoices.'],
                    ['q'=>'What if my child misses a class?','a'=>'Classes are recorded, and the recording is added to the student portal after the class, so your child can catch up.'],
                    ['q'=>'Who are the teachers?','a'=>'Every teacher applies with their qualifications, IC and documents, and is reviewed and approved by our team before teaching. You can see our teachers and the subjects they teach on the Our Teachers page.'],
                    ['q'=>'How do I contact you?','a'=>'Email us at '.config('company.email').' or call '.config('company.phone').'.'],
                ];
            @endphp
            <div class="space-y-3">
                @foreach ($faqs as $idx => $faq)
                <div class="card cursor-pointer" @click="open = open === {{ $idx }} ? null : {{ $idx }}">
                    <div class="flex items-center justify-between gap-4">
                        <h3 class="font-heading font-bold text-charcoal text-sm md:text-base">{{ $faq['q'] }}</h3>
                        <svg class="w-5 h-5 text-primary flex-shrink-0 transition-transform" :class="open === {{ $idx }} ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </div>
                    <div x-show="open === {{ $idx }}" x-transition class="mt-3 pt-3 border-t border-gray-100">
                        <p class="text-muted text-sm leading-relaxed">{{ $faq['a'] }}</p>
                    </div>
                </div>
                @endforeach
            </div>
            <div class="text-center mt-10">
                <p class="text-muted mb-4">Still have questions?</p>
                <a href="mailto:{{ config('company.email') }}" class="btn-primary">Email Us</a>
                <a href="tel:{{ config('company.phone_tel') }}" class="btn-secondary ml-2">Call {{ config('company.phone') }}</a>
            </div>
        </div>
    </section>
</x-app-layout>
