<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

/** Termos de uso e política de privacidade (públicos; aceitos na contratação online). */
class LegalController extends Controller
{
    public function terms(): View
    {
        return view('public.terms', ['legal' => config('wsfacilitsaude.legal')]);
    }

    public function privacy(): View
    {
        return view('public.privacy', ['legal' => config('wsfacilitsaude.legal')]);
    }
}
