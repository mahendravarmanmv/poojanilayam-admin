Namaste {!! $name !!},

{!! $intro !!}

@if ($meet && $meet['url'])
Join on Google Meet, {!! $meet['when'] !!}: {!! $meet['url'] !!}
@if ($newLink)
This is a new link. Please do not use an earlier one.
@endif
It works best on a phone with the Google Meet app, or in the Chrome browser. No Google account is needed. Please allow the camera and microphone when you join. Please do not share this link with anyone else.
@if ($familyTip)
Tip: please join together as a family on one device. A free call with three or more devices ends after 60 minutes.
@endif

@elseif ($meet)
This pooja is on Google Meet. Your link to join on {!! $meet['when'] !!} will follow by email.

@endif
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
