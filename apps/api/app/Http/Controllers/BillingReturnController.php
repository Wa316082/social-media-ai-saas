<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Browser return from the SSLCOMMERZ hosted checkout.
 *
 * The gateway's server-to-server callbacks (IPN / success / fail / cancel
 * under /api/v1/billing/sslcommerz/*) are untouched — they are the only
 * thing that can verify a payment and fulfil a subscription. This route
 * is only for the customer's browser: it redirects them to the web app's
 * status page, which polls the authoritative subscription and payment
 * APIs. It grants nothing by itself and never calls the Finalizer.
 */
class BillingReturnController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $result = $request->query('result', 'success');
        $result = in_array($result, ['success', 'fail', 'cancel'], true)
            ? $result
            : 'success';

        $query = array_filter([
            'tran_id' => is_string($request->query('tran_id')) ? $request->query('tran_id') : null,
            'result' => $result,
        ]);

        $base = rtrim((string) config('app.web_url', 'http://localhost:3000'), '/');

        return redirect()->away($base.'/app/billing/status?'.http_build_query($query));
    }
}
