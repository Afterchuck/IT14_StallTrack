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
 * Stores the enabled e-wallet channels and the QR/account details vendors use when submitting payments.
 */
class AdminPaymentMethodController extends Controller
{
    private const PROVIDERS = ['E-Wallet', 'Maya'];

    /**
     * Ensure both supported channels exist so the admin can configure either one.
     */
    public function index(): View
    {
        $channels = collect(self::PROVIDERS)->mapWithKeys(function (string $provider): array {
            return [$provider => PaymentChannel::firstOrCreate(
                ['provider' => $provider],
                ['is_enabled' => true, 'is_default' => $provider === 'E-Wallet'],
            )];
        });

        return view('admin.payments.methods', ['channels' => $channels]);
    }

    /**
     * Save both channels together and remove replaced QR files only after the database update succeeds.
     */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'default_channel' => ['required', 'in:E-Wallet,Maya'],
            'channels' => ['required', 'array'],
            'channels.E-Wallet' => ['required', 'array'],
            'channels.Maya' => ['required', 'array'],
            'channels.E-Wallet.enabled' => ['required', 'boolean'],
            'channels.Maya.enabled' => ['required', 'boolean'],
            'channels.E-Wallet.account_name' => ['nullable', 'string', 'max:120'],
            'channels.Maya.account_name' => ['nullable', 'string', 'max:120'],
            'channels.E-Wallet.receiving_number' => ['nullable', 'string', 'max:40'],
            'channels.Maya.receiving_number' => ['nullable', 'string', 'max:40'],
            'channels.E-Wallet.instructions' => ['nullable', 'string', 'max:500'],
            'channels.Maya.instructions' => ['nullable', 'string', 'max:500'],
            'channels.E-Wallet.qr' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'channels.Maya.qr' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        if (! $data['channels'][$data['default_channel']]['enabled']) {
            throw ValidationException::withMessages(['default_channel' => 'The default checkout channel must be enabled.']);
        }

        $oldQrPaths = [];
        $newQrPaths = [];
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
                        'is_default' => $provider === $data['default_channel'],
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

        foreach ($oldQrPaths as $provider => $oldQrPath) {
            $newQrPath = PaymentChannel::where('provider', $provider)->value('qr_path');
            if ($oldQrPath && $oldQrPath !== $newQrPath) {
                Storage::disk('public')->delete($oldQrPath);
            }
        }

        return redirect()->route('payment-methods.index')->with('success', 'Payment methods saved.');
    }
}
