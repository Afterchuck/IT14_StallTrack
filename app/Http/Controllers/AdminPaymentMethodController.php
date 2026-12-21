<?php

namespace App\Http\Controllers;

use App\Models\PaymentChannel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Stores the E-Wallet channel and the QR/account details vendors use when submitting payments.
 */
class AdminPaymentMethodController extends Controller
{
    private const PROVIDERS = ['E-Wallet'];

    /**
     * Ensure the supported channel exists so the admin can configure it. It stays disabled until a QR code is uploaded.
     */
    public function index(): View
    {
        // Load the E-Wallet channel, creating it switched off the first time.
        $channels = collect(self::PROVIDERS)->mapWithKeys(function (string $provider): array {
            return [$provider => PaymentChannel::firstOrCreate(
                ['provider' => $provider],
                ['is_enabled' => false, 'is_default' => true],
            )];
        });

        return view('admin.payments.methods', ['channels' => $channels]);
    }

    /**
     * Save the channel and remove a replaced QR file only after the database update succeeds.
     */
    public function update(Request $request): RedirectResponse
    {
        // Check the form: on/off switch, account details and an optional QR image up to 5 MB.
        $data = $request->validate([
            'channels' => ['required', 'array'],
            'channels.E-Wallet' => ['required', 'array'],
            'channels.E-Wallet.enabled' => ['required', 'boolean'],
            'channels.E-Wallet.account_name' => ['nullable', 'string', 'max:120'],
            'channels.E-Wallet.receiving_number' => ['nullable', 'string', 'max:40'],
            'channels.E-Wallet.instructions' => ['nullable', 'string', 'max:500'],
            'channels.E-Wallet.qr' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        // A channel cannot be switched on without a QR code.
        foreach (self::PROVIDERS as $provider) {
            if ($data['channels'][$provider]['enabled']
                && ! $request->hasFile("channels.{$provider}.qr")
                && blank(PaymentChannel::where('provider', $provider)->value('qr_path'))) {
                throw ValidationException::withMessages(["channels.{$provider}.qr" => "Upload a QR code before enabling {$provider}."]);
            }
        }

        // Keep track of old and new QR files so the right ones can be deleted later.
        $oldQrPaths = [];
        $newQrPaths = [];
        // Save every channel together; if anything fails, delete the newly uploaded files.
        try {
            DB::transaction(function () use ($data, $request, &$oldQrPaths, &$newQrPaths): void {
                foreach (self::PROVIDERS as $provider) {
                    $attributes = $data['channels'][$provider];
                    $channel = PaymentChannel::firstOrNew(['provider' => $provider]);
                    $oldQrPaths[$provider] = $channel->qr_path;
                    $channel->fill([
                        'is_enabled' => $attributes['enabled'],
                        'account_name' => $attributes['account_name'] ?? null,
                        'receiving_number' => $attributes['receiving_number'] ?? null,
                        'instructions' => $attributes['instructions'] ?? null,
                        'is_default' => true,
                    ]);

                    if ($request->file("channels.{$provider}.qr")) {
                        $channel->qr_path = $request->file("channels.{$provider}.qr")->store('payment-channel-qrs', 'public');
                        $newQrPaths[] = $channel->qr_path;
                    }

                    $channel->save();
                }
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($newQrPaths);
            throw $exception;
        }

        // Delete QR images that were replaced, only after the save succeeded.
        foreach ($oldQrPaths as $provider => $oldQrPath) {
            $newQrPath = PaymentChannel::where('provider', $provider)->value('qr_path');
            if ($oldQrPath && $oldQrPath !== $newQrPath) {
                Storage::disk('public')->delete($oldQrPath);
            }
        }

        // Back to the page with a confirmation.
        return redirect()->route('payment-methods.index')->with('success', 'Payment methods saved.');
    }
}
