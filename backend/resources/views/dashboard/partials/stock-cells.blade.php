{{-- Les quatre cases du stock dans un tableau : chaque chiffre ouvre sa liste. --}}
<td><a class="cd-num {{ $figures['stockouts'] > 0 ? 'cd-alert' : '' }}" href="{{ $link('modules.analyses', ['status' => 'stockout']) }}">{{ $figures['stockouts'] }}</a></td>
<td><a class="cd-num {{ $figures['low'] > 0 ? 'cd-alert' : '' }}" href="{{ $link('modules.analyses', ['status' => 'low']) }}">{{ $figures['low'] }}</a></td>
<td><a class="cd-num {{ $figures['risk'] > 0 ? 'cd-alert' : '' }}" href="{{ $link('modules.analyses.expiries', ['status' => 'risk']) }}">{{ $figures['risk'] }}</a></td>
<td><a class="cd-num" href="{{ $link('modules.analyses.expiries', ['status' => 'soon']) }}">{{ $figures['soon'] }}</a></td>
