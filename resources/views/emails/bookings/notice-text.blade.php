Namaste {!! $name !!},

{!! $intro !!}

@foreach ($sections as $title => $rows)
{!! strtoupper($title) !!}
@foreach ($rows as $label => $value)
{!! $label !!}: {!! str_replace("\n", ', ', $value) !!}
@endforeach

@endforeach
@if ($button)
{!! $button[0] !!}: {!! $button[1] !!}

@endif
@if ($note)
{!! $note !!}

@endif
Need help? Write to {!! $support['email'] !!} or call {!! $support['phone'] !!}.

With blessings,
Team Pooja Go

{!! $reason !!}
