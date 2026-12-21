{{-- Phone: the child this page is about. With more than one child (or on Home, where a
     child can be added) a tap opens the list to switch.
     children, child: from the controller; route: the page's route name;
     addChild: true on Home, where the Add child form lives. --}}
@php
    $addChild ??= false;
    $initialsOf = fn ($student) => collect(preg_split('/\s+/', trim($student->user->name ?? 'S')))
        ->filter()->take(2)->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->join('');
    $canSwitch = $children->count() > 1 || $addChild;
    // Two or three children fit in one row of tabs; more open a list.
    $asTabs = $child && $children->count() > 1 && $children->count() <= 3;
    $tabName = function ($student) use ($children) {
        $first = \App\Support\ShortName::first($student->user->name ?? 'Student');
        $twice = $children->filter(fn ($c) => \App\Support\ShortName::first($c->user->name ?? 'Student') === $first)->count() > 1;

        return $twice ? \App\Support\ShortName::own($student->user->name ?? 'Student') : $first;
    };
    $position = $child ? $children->search(fn ($c) => $c->id === $child->id) : false;
    $childLine = $child
        ? collect([$child->level, $children->count() > 1 && $position !== false ? ($position + 1).' of '.$children->count().' children' : null])->filter()->join(', ')
        : null;
@endphp
@if($child || $addChild)
<div class="m-only" x-data="{ pickChild: false }">
    @if($asTabs)
        <div class="m-switch">
            <nav class="m-seg" style="--n: {{ $children->count() }}" aria-label="Choose a child">
                @foreach($children as $c)
                    <a href="{{ route($route, ['child_id' => $c->id]) }}" @if($c->id === $child->id) aria-current="true" @endif>
                        <span class="truncate">{{ $tabName($c) }}</span>
                        @if($c->is_restricted ?? false)<span class="m-flag"></span><span class="sr-only">, fees overdue</span>@endif
                    </a>
                @endforeach
            </nav>
            @if($addChild)
                <button type="button" class="m-icon-btn" @click="showAddChildModal = true" aria-label="Add or connect a child"><x-mobile-icon name="plus" /></button>
            @endif
        </div>
    @elseif($child)
        @if($canSwitch)
            <button type="button" class="m-list m-row" @click="pickChild = true" aria-haspopup="dialog" :aria-expanded="pickChild">
        @else
            <div class="m-list m-row">
        @endif
                <span class="m-avatar">{{ $initialsOf($child) }}</span>
                <span class="m-row-body">
                    <span class="m-row-title">{{ \App\Support\ShortName::own($child->user->name ?? 'Student') }}</span>
                    @if($childLine)<span class="m-row-sub">{{ $childLine }}</span>@endif
                </span>
                @if($child->is_restricted ?? false)
                    <span class="m-pill m-pill--bad">Fees overdue</span>
                @endif
                @if($canSwitch)
                    <span class="m-link">{{ $children->count() > 1 ? 'Switch' : 'Add child' }}</span>
                @endif
        @if($canSwitch)
            </button>
        @else
            </div>
        @endif
    @else
        <button type="button" class="m-btn m-btn--primary" @click="showAddChildModal = true">Add your child</button>
    @endif

    @if($canSwitch && ! $asTabs)
        <x-mobile-sheet show="pickChild" close="pickChild = false" label="Choose a child">
            <div class="flex items-center justify-between gap-3">
                <h2 class="m-sheet-title">Choose a child</h2>
                <button type="button" class="m-icon-btn" @click="pickChild = false" aria-label="Close"><x-mobile-icon name="close" /></button>
            </div>
            <div class="m-list">
                @foreach($children as $c)
                    <a href="{{ route($route, ['child_id' => $c->id]) }}" class="m-row" @if($child && $c->id === $child->id) aria-current="true" @endif>
                        <span class="m-avatar">{{ $initialsOf($c) }}</span>
                        <span class="m-row-body">
                            <span class="m-row-title">{{ $c->user->name ?? 'Student' }}</span>
                            <span class="m-row-sub">{{ $c->level ?? 'Level not set' }}{{ ($c->is_restricted ?? false) ? ', fees overdue' : '' }}</span>
                        </span>
                        @if($child && $c->id === $child->id)
                            <x-mobile-icon name="check" class="w-[20px] h-[20px] shrink-0 text-[var(--m-blue)]" />
                        @endif
                    </a>
                @endforeach
            </div>
            @if($addChild)
                <button type="button" class="m-btn" @click="pickChild = false; showAddChildModal = true">Add or connect a child</button>
            @endif
        </x-mobile-sheet>
    @endif
</div>
@endif
