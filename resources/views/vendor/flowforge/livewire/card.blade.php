{{--
    Flowforge's own board card (resources/views/livewire/card.blade.php, v4.1.0),
    copied so a task's card image can sit above the title flowforge renders itself.
    The package swaps it in by putting this directory in front of flowforge's own on
    the `flowforge::` view namespace — see FinisterreServiceProvider::registerBoardCardView().
    Everything below the cover block is flowforge's, apart from the x-init on the card
    root (see there); re-diff it against the vendor file after an upgrade.
--}}
@props(['columnId', 'record'])

@php
    $processedRecordActions = $this->getBoard()->getBoardRecordActions($record);
    $hasActions = !empty($processedRecordActions);
    $cardAction = $this->getBoard()->getCardAction();
    $hasCardAction = $cardAction !== null;
    $hasPositionIdentifier = $this->getBoard()->getPositionIdentifierAttribute() !== null;

    // A card action configured with a url must navigate like a native link instead of
    // mounting a modal, so middle-click, cmd-click and "copy link" keep working.
    //
    // The rule is Filament's own, taken from ListRecords::table(): a url on the action
    // decides. There, recordAction() skips any action whose getUrl() is filled and
    // recordUrl() takes it instead, with no check of the action's modal state. An
    // action carrying both a url and a confirmation therefore renders as a plain link
    // in core too. Mirroring that keeps a board card and a table row behaving the same
    // way for the same action, which matters more than second-guessing the config.
    //
    // Only POST urls are excluded: those need a form rather than an anchor.
    $cardActionInstance = $this->getBoard()->resolveCardAction($processedRecordActions);
    $cardActionUrl = $cardActionInstance?->shouldPostToUrl()
        ? null
        : $cardActionInstance?->getUrl();
    $hasCardActionUrl = filled($cardActionUrl);

    // This view stands in for flowforge's for every board in the application, and a
    // host running a board of its own has records that know nothing about card
    // images. For those the block below simply never renders.
    $coverUrl = $record['model'] instanceof \Arzcode\Finisterre\Models\FinisterreTask
        ? $record['model']->coverUrl()
        : null;
    $coverPosition = $coverUrl ? $record['model']->coverPosition() : 50;
    $cardActionHref = $hasCardActionUrl
        ? \Filament\Support\generate_href_html(
            $cardActionUrl,
            $cardActionInstance->shouldOpenUrlInNewTab(),
            hasNestedClickEventHandler: true,
        )
        : null;
@endphp

<div
    @class([
        'flowforge-card mb-3 bg-white dark:bg-gray-900 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden transition-all duration-200 hover:shadow-md',
        'cursor-pointer' => $hasActions || $hasCardAction,
        'cursor-pointer transition-all duration-100 ease-in-out hover:shadow-lg hover:border-gray-400 active:shadow-md' => $hasCardAction,
        'cursor-grab hover:cursor-grabbing' => $hasPositionIdentifier,
        'cursor-default' => !$hasActions && !$hasCardAction && !$hasPositionIdentifier,
    ])
    x-sortable-item="{{ $record['id'] }}"
    {{-- The whole card is the drag handle, and the column's Sortable (Filament's x-sortable) starts a drag on the
         first touch move, so a swipe meant to scroll moved the card to another column. On a touch screen a card
         now drags after a long press, and moving the finger before that scrolls instead. The mouse is unchanged.
         SortableJS reads these options at each drag start, so the instances are adjusted rather than rebuilt. A card
         whose column has them already stops there, so a big board does one search of its columns, not one per card.
         Otherwise every column of the board is set, empty ones too: a card dropped into one keeps its element and
         runs no init, and a column rebuilt by Livewire brings new cards, which set it again. --}}
    x-init="$nextTick(() => {
        if ($el.closest('[x-sortable]')?.sortable?.options.delayOnTouchOnly) {
            return
        }

        ($el.closest('[x-data^=flowforge]') ?? document).querySelectorAll('[x-sortable][x-sortable-group]').forEach((column) => {
            const sortable = column.sortable

            if (! sortable || sortable.options.delayOnTouchOnly) {
                return
            }

            sortable.option('delay', 300)
            sortable.option('delayOnTouchOnly', true)
            sortable.option('touchStartThreshold', 5)
        })
    })"
    data-card-id="{{ $record['id'] }}"
    @if($hasPositionIdentifier)
        x-sortable-handle
    @endif
    data-position="{{ $record['position'] ?? '' }}"
>
    <div class="flowforge-card-content">
        {{-- The card image, full-bleed: the shell above is already rounded and
             clips its overflow, so the picture takes the whole top of the card. It
             opens the task like the rest of the card does. --}}
        @if($coverUrl)
            @if($hasCardActionUrl)
                <a {{ $cardActionHref }} class="block">
                    <img src="{{ $coverUrl }}" alt="{{ $record['title'] }}" loading="lazy"
                         class="block h-32 w-full object-cover"
                         style="object-position: 50% {{ $coverPosition }}%"/>
                </a>
            @else
                <img
                    src="{{ $coverUrl }}"
                    alt="{{ $record['title'] }}"
                    loading="lazy"
                    class="block h-32 w-full object-cover"
                    {{-- One style attribute: a browser ignores every one after the first. --}}
                    style="object-position: 50% {{ $coverPosition }}%;{{ $hasCardAction && $cardAction ? ' cursor: pointer;' : '' }}"
                    @if($hasCardAction && $cardAction)
                        wire:click="mountAction('{{ $cardAction }}', [], @js(['recordKey' => $record['id']]))"
                    @endif
                />
            @endif
        @endif

        <div class="flex items-start justify-between mb-2">
            <h4 class="text-sm font-semibold text-gray-900 dark:text-white p-3"
                @if($hasCardAction && $cardAction && !$hasCardActionUrl)
                    wire:click="mountAction('{{ $cardAction }}', [], @js(['recordKey' => $record['id']]))"
                style="cursor: pointer;"
                @endif
            >
                @if($hasCardActionUrl)
                    <a {{ $cardActionHref }} class="block">
                        {{ $record['title'] }}
                    </a>
                @else
                    {{ $record['title'] }}
                @endif
            </h4>

            @if($hasActions)
                <div class="m-3">
                    <x-filament-actions::group :actions="$processedRecordActions"/>
                </div>
            @endif
        </div>

        <div class="px-3 pb-3"
             @if($hasCardAction && $cardAction && !$hasCardActionUrl)
                 wire:click="mountAction('{{ $cardAction }}', [], @js(['recordKey' => $record['id']]))"
             style="cursor: pointer;"
            @endif
        >
            {{-- Render card schema with compact spacing --}}
            @if(filled($record['schema']))
                @if($hasCardActionUrl)
                    <a {{ $cardActionHref }} class="block">
                        {{ $record['schema'] }}
                    </a>
                @else
                    {{ $record['schema'] }}
                @endif
            @endif
        </div>
    </div>
</div>
