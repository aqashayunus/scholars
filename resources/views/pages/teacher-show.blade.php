<x-app-layout>
    @php
        // Only what the teacher entered in their profile: no sample CVs, ratings or claims.
        $teacherName = $teacher->user->name;
        $qualification = $teacher->qualification ?: $teacher->specialization;
        $experience = $teacher->experience_years ? (int) $teacher->experience_years : null;
        $bio = trim((string) $teacher->bio);
        $style = trim((string) $teacher->teaching_style);
        $photo = $teacher->photoUrl();
        $initials = collect(preg_split('/\s+/', trim($teacherName)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
        $subjectNames = $teacher->publicSubjectNames();
        $levels = $teacher->publicLevels();
        $levelLabels = ['primary' => 'Primary (Year 4–6)', 'secondary' => 'Secondary (Form 1–5)'];
        $company = config('company');
    @endphp

    <x-slot name="title">{{ $teacherName }} — Teacher Profile</x-slot>

    {{-- HERO HEADER --}}
    <section class="bg-gradient-to-br from-primary-950 via-primary-900 to-navy text-white py-16 lg:py-20 relative overflow-hidden">
        <div class="absolute inset-0 pointer-events-none">
            <div class="absolute -top-32 -right-32 w-96 h-96 bg-white/5 rounded-full blur-3xl"></div>
            <div class="absolute -bottom-32 -left-32 w-96 h-96 bg-white/5 rounded-full blur-3xl"></div>
        </div>

        <div class="relative max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-col md:flex-row items-center md:items-start gap-6 md:gap-8 text-center md:text-left">
                <div class="relative w-32 h-32 md:w-40 md:h-40 rounded-3xl overflow-hidden border-4 border-white/20 shadow-2xl flex-shrink-0 bg-primary-800">
                    @if ($photo)
                        <img src="{{ $photo }}" alt="{{ $teacherName }}" class="w-full h-full object-cover object-top">
                    @else
                        <div class="w-full h-full flex items-center justify-center font-heading font-black text-5xl text-white/90">{{ $initials }}</div>
                    @endif
                </div>

                <div class="flex-1">
                    <h1 class="font-heading font-black text-3xl md:text-4xl lg:text-5xl text-white mb-2 tracking-tight">{{ $teacherName }}</h1>
                    @if ($qualification || $experience)
                        <p class="text-white/80 text-base md:text-lg font-medium mb-4">
                            {{ $qualification }}{{ $qualification && $experience ? ' • ' : '' }}{{ $experience ? $experience.'+ years teaching experience' : '' }}
                        </p>
                    @endif

                    @if ($subjectNames || $levels)
                        <div class="flex flex-wrap items-center justify-center md:justify-start gap-2 text-xs sm:text-sm font-bold">
                            @foreach ($levels as $lv)
                                <span class="bg-white/15 px-3.5 py-1.5 rounded-xl">{{ $levelLabels[$lv] ?? ucfirst($lv) }}</span>
                            @endforeach
                            @foreach ($subjectNames as $sn)
                                <span class="bg-white/10 px-3.5 py-1.5 rounded-xl">{{ $sn }}</span>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="absolute -bottom-1 left-0 right-0 overflow-hidden leading-none pointer-events-none z-10">
            <svg viewBox="0 0 1440 48" fill="none" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg" class="w-full h-10 block">
                <path d="M0,20 Q720,48 1440,20 L1440,48 L0,48 Z" fill="#ffffff"/>
            </svg>
        </div>
    </section>

    {{-- MAIN CONTENT --}}
    <section class="py-16 bg-white">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid lg:grid-cols-3 gap-8">
                <div class="lg:col-span-2 space-y-8">
                    <div class="bg-surface rounded-3xl p-6 md:p-8 border border-gray-100 shadow-sm">
                        <h2 class="font-heading font-extrabold text-xl text-charcoal mb-4">About {{ $teacherName }}</h2>
                        @if ($bio !== '')
                            <p class="text-muted leading-relaxed text-sm md:text-base whitespace-pre-line">{{ $bio }}</p>
                        @else
                            <p class="text-muted leading-relaxed text-sm md:text-base">
                                {{ $teacherName }} teaches {{ $subjectNames ? implode(', ', $subjectNames) : 'live online classes' }} at Olympian Scholars.
                            </p>
                        @endif
                    </div>

                    @if ($style !== '')
                        <div class="bg-surface rounded-3xl p-6 md:p-8 border border-gray-100 shadow-sm">
                            <h2 class="font-heading font-extrabold text-xl text-charcoal mb-4">Teaching Style & Approach</h2>
                            <p class="text-muted leading-relaxed text-sm md:text-base whitespace-pre-line">{{ $style }}</p>
                        </div>
                    @endif

                    <div class="bg-surface rounded-3xl p-6 md:p-8 border border-gray-100 shadow-sm">
                        <h2 class="font-heading font-extrabold text-xl text-charcoal mb-4">How classes work</h2>
                        <div class="grid sm:grid-cols-2 gap-4">
                            @foreach ([
                                ['Live online classes', 'Small classes on Google Meet. Students join from the student portal.'],
                                ['A recording after every class', 'Missed a class or want to revise? Watch it again in the portal.'],
                                ['Tasks and quizzes', 'Practice set by the teacher, with marks and feedback in the portal.'],
                                ['Parent portal', 'Parents follow attendance, tasks and progress.'],
                            ] as [$h, $d])
                                <div class="bg-white p-4 rounded-2xl border border-gray-100 shadow-xs">
                                    <h4 class="font-heading font-bold text-charcoal text-sm mb-1">{{ $h }}</h4>
                                    <p class="text-muted text-xs leading-relaxed">{{ $d }}</p>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- SIDEBAR --}}
                <div>
                    <div class="bg-surface rounded-3xl p-6 border border-gray-200 shadow-lg lg:sticky lg:top-24">
                        <span class="inline-block bg-emerald-50 text-emerald-700 text-xs font-semibold px-3 py-1 rounded-full mb-3 uppercase tracking-wider">Free Trial Class</span>
                        <h3 class="font-heading font-extrabold text-xl text-charcoal mb-2">Try a class for free</h3>
                        <p class="text-muted text-xs leading-relaxed mb-6">Your first 1-hour class is free, with no commitment. Register to get started.</p>

                        <a href="{{ route('register') }}" class="btn-primary w-full justify-center mb-3 py-3.5 text-sm font-extrabold shadow-md">Register Now</a>
                        <a href="{{ route('pricing') }}" class="btn-secondary w-full justify-center py-3 text-xs font-bold mb-5">See Pricing</a>

                        <div class="text-xs text-muted space-y-1.5 border-t border-gray-200 pt-4">
                            <p>Questions? Call <a href="tel:{{ $company['phone_tel'] }}" class="font-semibold text-primary hover:underline">{{ $company['phone'] }}</a></p>
                            <p>or email <a href="mailto:{{ $company['email'] }}" class="font-semibold text-primary hover:underline break-all">{{ $company['email'] }}</a></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</x-app-layout>
