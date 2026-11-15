<table class="panel" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="panel-content" align="{{ app()->getLocale() === 'ar' ? 'right' : 'left' }}">
{{ Illuminate\Mail\Markdown::parse($slot) }}
</td>
</tr>
</table>
