@props(['url'])
<tr>
<td class="header" align="{{ app()->getLocale() === 'ar' ? 'right' : 'left' }}">
<a href="{{ $url }}" dir="{{ preg_match('/[\x{0600}-\x{06FF}]/u', (string) $slot) ? 'rtl' : 'ltr' }}">{{ trim($slot) === 'Laravel' ? 'CartJoin' : $slot }}</a>
</td>
</tr>
