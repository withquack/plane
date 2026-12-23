{{-- Which company a page is from, as the last line of every page that isn't a server's screen (config/livery.php, company):
     its name leads to where its address, email and telephone number are. Its number is kept on one line, with what it is. --}}
@if ($company = config('livery.company'))
    @php([$name, $rest] = [\Illuminate\Support\Str::before($company, ','), \Illuminate\Support\Str::after($company, \Illuminate\Support\Str::before($company, ','))])
    <footer class="lv-foot"><a href="{{ config('livery.company_url') }}">{{ $name }}</a>{{ str_replace('no. ', "no.\u{00A0}", $rest) }}</footer>
@endif
