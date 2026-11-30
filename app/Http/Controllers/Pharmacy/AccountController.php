<?php

namespace App\Http\Controllers\Pharmacy;

use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Models\PharmacyDocument;
use App\Services\OnboardingService;
use App\Services\PrivateFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountController extends Controller
{
    public function home(Request $request): RedirectResponse
    {
        return redirect()->route($request->user()->canShop() ? 'pharmacy.catalog' : 'pharmacy.status');
    }

    public function status(Request $request): View
    {
        $pharmacy = $request->user()->pharmacy->load('documents');

        return view('pharmacy.status', [
            'pharmacy' => $pharmacy,
            'documents' => $pharmacy->currentDocuments(),
            'documentTypes' => DocumentType::cases(),
            'history' => $pharmacy->statusChanges()->latest('id')->get(),
        ]);
    }

    public function uploadDocument(Request $request, string $type, OnboardingService $onboarding): RedirectResponse
    {
        $docType = DocumentType::tryFrom($type) ?? abort(404);
        $request->validate(
            ['file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.config('sendian.uploads.document_max_kb')]],
            [],
            ['file' => $docType->label()],
        );
        $onboarding->uploadReplacement($request->user()->pharmacy, $docType, $request->file('file'), $request->user());

        return redirect()->route('pharmacy.status')->with('status', __('The document was uploaded.'));
    }

    public function document(PharmacyDocument $document, PrivateFiles $files): StreamedResponse
    {
        Gate::authorize('view-document', $document);

        return $files->download($document->path, $document->original_name, $document->mime, true);
    }

    public function logo(Request $request, PrivateFiles $files): StreamedResponse
    {
        $pharmacy = $request->user()->pharmacy;
        abort_unless($pharmacy->logo_path !== null, 404);

        return $files->download($pharmacy->logo_path, 'logo', str_ends_with($pharmacy->logo_path, '.png') ? 'image/png' : 'image/jpeg', true);
    }

    public function profile(Request $request): View
    {
        return view('pharmacy.profile', ['pharmacy' => $request->user()->pharmacy, 'user' => $request->user()]);
    }

    public function updateProfile(Request $request, PrivateFiles $files): RedirectResponse
    {
        $data = $request->validate([
            'contact_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^[0-9+()\-\s]{6,40}$/'],
            'address_line' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:120'],
            'area' => ['nullable', 'string', 'max:120'],
            'delivery_notes' => ['nullable', 'string', 'max:1000'],
            'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:'.config('sendian.uploads.logo_max_kb')],
        ]);
        $pharmacy = $request->user()->pharmacy;
        if ($request->hasFile('logo')) {
            $data['logo_path'] = $files->store($request->file('logo'), "pharmacies/{$pharmacy->id}/logo")['path'];
        }
        unset($data['logo']);
        $pharmacy->update($data);
        $request->user()->update(['name' => $data['contact_name']]);

        return redirect()->route('pharmacy.profile')->with('status', __('Your details were saved.'));
    }
}
