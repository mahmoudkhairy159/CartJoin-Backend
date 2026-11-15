<table class="subcopy" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ app()->getLocale() === 'ar' ? 'right' : 'left' }}">
{!! str_replace('<span class="break-all">', '<span class="break-all" dir="ltr">', (string) Illuminate\Mail\Markdown::parse($slot)) !!}
</td>
</tr>
</table>
