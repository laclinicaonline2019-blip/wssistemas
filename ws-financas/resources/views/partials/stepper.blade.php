{{-- 1.1.18 — etapas da contratação: dados → plano → WhatsApp → pagamento → liberado --}}
@php($steps = ['dados' => 'Seus dados', 'plano' => 'Plano', 'whatsapp' => 'WhatsApp', 'pagamento' => 'Pagamento', 'concluido' => 'Liberado'])
@php($keys = array_keys($steps))
@php($pos = array_search($current, $keys, true))
<ol class="stepper" aria-label="Etapas da contratação">
@foreach ($steps as $k => $label)
  @php($i = array_search($k, $keys, true))
  <li class="{{ $i < $pos ? 'done' : ($i === $pos ? 'now' : '') }}" @if($i === $pos) aria-current="step" @endif><span class="n">{{ $i < $pos ? '✓' : $i + 1 }}</span><span class="t">{{ $label }}</span></li>
@endforeach
</ol>
