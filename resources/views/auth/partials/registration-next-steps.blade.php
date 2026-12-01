{{--
    "What happens next" after registering. No prices and no pay button here:
    fees are handled later from the portal (and not at all during the free trial).
    @param bool $forParent  wording for a parent (true) or a student (false)
--}}
@php
    $trialUntil = \App\Services\InvoiceService::freeTrialUntil();
    $steps = [
        [
            'title' => 'Log in to your portal',
            'text' => $forParent
                ? 'Use your email address and password at '.parse_url(route('login'), PHP_URL_HOST).'/login. Your child logs in with their own email.'
                : 'Use your email address and password at '.parse_url(route('login'), PHP_URL_HOST).'/login.',
        ],
        [
            'title' => 'See the class timetable',
            'text' => $forParent
                ? 'Your child\'s live classes appear in the portal as soon as they are scheduled. We will also notify you by email.'
                : 'Your live classes appear under Timetable as soon as they are scheduled. We will also notify you by email.',
        ],
        $trialUntil
            ? [
                'title' => 'Enjoy the free trial',
                'text' => 'Classes are free until '.$trialUntil->format('j F Y').'. Nothing to pay now. Before the trial ends, we will ask whether you would like to continue.',
            ]
            : [
                'title' => 'Fees, when they are due',
                'text' => 'Any fees will be sent to your email and shown under Fees in your portal. Nothing needs to be paid on this page.',
            ],
    ];

    // Self-registered accounts must verify their email first (2026-12-01).
    $user = auth()->user();
    if ($user && ! $user->hasVerifiedEmail()) {
        array_unshift($steps, [
            'title' => 'Verify your email',
            'text' => 'We sent a verification link to '.$user->email.'. Open it to unlock your portal. Check Spam or Promotions if you don\'t see it.',
        ]);
    }
@endphp

<div class="card mb-6 text-left">
    <p class="text-xs font-semibold text-muted uppercase tracking-wide mb-4">What happens next</p>
    <ol class="space-y-4">
        @foreach ($steps as $i => $step)
            <li class="flex items-start gap-3">
                <span class="w-7 h-7 shrink-0 rounded-full bg-primary-50 text-primary text-xs font-bold flex items-center justify-center">{{ $i + 1 }}</span>
                <div>
                    <p class="text-sm font-semibold text-charcoal">{{ $step['title'] }}</p>
                    <p class="text-xs text-muted mt-0.5 leading-relaxed">{{ $step['text'] }}</p>
                </div>
            </li>
        @endforeach
    </ol>
</div>
