<tr>
<td class="footer-cell" align="{{ app()->getLocale() === 'ar' ? 'right' : 'left' }}">
<table class="footer" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ app()->getLocale() === 'ar' ? 'right' : 'left' }}">
{{ Illuminate\Mail\Markdown::parse($slot) }}
</td>
</tr>
</table>
</td>
</tr>
