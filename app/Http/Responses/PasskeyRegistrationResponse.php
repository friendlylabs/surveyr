<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Passkeys\Http\Responses\PasskeyRegistrationResponse as BaseResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * PasskeyRegistrationResponse
 *
 * laravel/passkeys' answer to a passkey being added, naming it by its hash (App\Models\Passkey) rather than its id, so
 * the profile page removes it by hash too.
 */
class PasskeyRegistrationResponse extends BaseResponse
{
    /**
     * The package's response, its id swapped for the passkey's hash.
     *
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        $response = parent::toResponse($request);
        if ($response instanceof JsonResponse && $this->passkey?->getAttribute('hash')) {
            $response->setData(['id' => $this->passkey->getAttribute('hash')] + $response->getData(true));
        }

        return $response;
    }
}
