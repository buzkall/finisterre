<x-filament-panels::page>
    {{-- The page has no heading, so its header actions are the header's only
         child and would sit at the left. Keep the delete button at the right,
         where it is on the task page. Only this page renders this rule. --}}
    <style>
        .fi-header {
            justify-content: flex-end;
        }
    </style>

    {{ $this->content }}

    @include('finisterre::comments.view', ['record' => $record])
</x-filament-panels::page>
