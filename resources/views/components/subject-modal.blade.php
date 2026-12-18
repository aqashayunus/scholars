{{--
    Public subject pop-up (home subject carousel, Subjects page).
    Shows real data only, passed by the caller from Subject::publicPreview():
    name, level, description, the per-subject price, and the real teachers.
    (Replaced the sample "preview class" with invented teachers, ratings and comments, 2026-11-30.)
--}}
<div x-data="subjectModalHandler()"
     x-on:open-subject-modal.window="openModal($event.detail)"
     x-on:keydown.escape.window="closeModal()"
     x-show="isOpen"
     x-cloak
     style="display: none;"
     class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4 sm:p-6"
     role="dialog" aria-modal="true">
    <div x-show="isOpen" x-transition.opacity @click="closeModal()" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm"></div>

    <div x-show="isOpen"
         x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
         x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"
         class="relative w-full max-w-lg bg-white rounded-3xl shadow-2xl z-10 my-auto max-h-[92vh] overflow-y-auto">

        <div class="bg-gradient-to-br from-primary-950 via-primary-900 to-navy text-white px-6 pt-6 pb-7 rounded-t-3xl relative">
            <button type="button" @click="closeModal()" class="absolute top-4 right-4 w-9 h-9 rounded-full bg-white/10 hover:bg-white/20 flex items-center justify-center" aria-label="Close">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
            <div class="flex flex-wrap gap-2 mb-3 pr-10">
                <span class="text-[11px] font-bold uppercase tracking-wider bg-white/15 px-2.5 py-1 rounded-md" x-text="subject.track"></span>
                <span class="text-[11px] font-bold uppercase tracking-wider bg-amber-400 text-primary-950 px-2.5 py-1 rounded-md" x-show="subject.level" x-text="subject.level"></span>
            </div>
            <h3 class="font-heading font-extrabold text-2xl leading-tight pr-10" x-text="subject.name"></h3>
            <p class="text-white/75 text-sm mt-2" x-show="subject.description" x-text="subject.description"></p>
        </div>

        <div class="p-6 space-y-5">
            {{-- The full description, formatted (App\Support\SubjectDescription::html, safe HTML) --}}
            <div x-show="subject.details" class="subject-details text-sm text-charcoal leading-relaxed" x-html="subject.details"></div>

            <div x-show="subject.price" class="flex items-center justify-between gap-3 rounded-2xl bg-emerald-50 border border-emerald-100 px-4 py-3">
                <div>
                    <p class="text-sm font-bold text-charcoal">Pay per subject</p>
                    <p class="text-xs text-muted">or save with a monthly package</p>
                </div>
                <p class="text-right"><span class="font-stats font-bold text-2xl text-emerald-700" x-text="subject.price ? '{{ config('pricing.currency') }}' + subject.price : ''"></span><span class="block text-[11px] text-muted">per month</span></p>
            </div>

            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-gray-500 mb-2">What's included</p>
                <ul class="space-y-2 text-sm text-charcoal">
                    @foreach (['Live online classes on Google Meet, in small groups', 'A recording after every class', 'Tasks and quizzes with marks and feedback', 'Parent portal: attendance and progress'] as $point)
                        <li class="flex items-start gap-2">
                            <svg class="w-4 h-4 mt-0.5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                            <span>{{ $point }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <div x-show="subject.teachers && subject.teachers.length">
                <p class="text-xs font-bold uppercase tracking-wider text-gray-500 mb-2">Taught by</p>
                <div class="flex flex-wrap gap-2">
                    <template x-for="t in (subject.teachers || [])" :key="t.url">
                        <a :href="t.url" class="text-sm font-semibold text-primary bg-primary-50 hover:bg-primary-100 px-3 py-1.5 rounded-xl" x-text="t.name"></a>
                    </template>
                </div>
            </div>

            <div class="rounded-2xl bg-amber-50 border border-amber-100 px-4 py-3 text-sm">
                <span class="font-bold text-amber-800">Free trial class.</span>
                <span class="text-amber-900/80">Your first 1-hour class is free.</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <a href="{{ route('register') }}" class="btn-primary w-full justify-center">Register Now</a>
                <a :href="subject.url || '{{ route('subjects') }}'" class="btn-secondary w-full justify-center">Subject Details</a>
            </div>
            <p class="text-center text-xs text-muted">
                <a href="{{ route('pricing') }}" class="font-semibold text-primary hover:underline">See all prices</a>
                · Questions? <a href="tel:{{ config('company.phone_tel') }}" class="font-semibold text-primary hover:underline">{{ config('company.phone') }}</a>
            </p>
        </div>
    </div>
</div>

<script>
    function subjectModalHandler() {
        return {
            isOpen: false,
            subject: { name: '', track: '', level: '', description: '', details: '', price: null, teachers: [], url: '' },
            openModal(data) {
                // Callers pass Subject::publicPreview(); a plain name still works.
                const d = (typeof data === 'object' && data !== null) ? data : { name: String(data || '') };
                this.subject = {
                    name: d.name || d.title || '',
                    track: d.track || '',
                    level: d.level || '',
                    description: d.description || '',
                    details: d.details || '',
                    price: d.price || null,
                    teachers: Array.isArray(d.teachers) ? d.teachers : [],
                    url: d.url || '',
                };
                this.isOpen = true;
                document.body.classList.add('overflow-hidden');
            },
            closeModal() {
                this.isOpen = false;
                document.body.classList.remove('overflow-hidden');
            },
        };
    }

    window.openSubjectModal = function (subjectData) {
        window.dispatchEvent(new CustomEvent('open-subject-modal', { detail: subjectData }));
    };
</script>
