<?php

namespace EasyTransac\Commerce\Api;

use EasyTransac\Commerce\Notification\Event;
use EasyTransac\Commerce\Order\PaymentRequest;
use EasyTransac\Commerce\Order\Plan;
use EasyTransac\Commerce\Support\Locale;
use EasyTransac\Core\Services;
use EasyTransac\Entities;
use EasyTransac\Requests;
use EasyTransac\Responses\StandardResponse;

/**
 * Calls the API with one key. Responses are signed by the API and checked by the SDK.
 */
class Gateway
{
    private const UNKNOWN_CLIENT = '179';

    /** @var string */
    private $apiKey;
    /** @var Settings */
    private $settings;

    public function __construct(string $apiKey, Settings $settings)
    {
        $this->apiKey = trim($apiKey);
        $this->settings = $settings;
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    /**
     * Hosted payment page (card, SEPA debit or Pay by Bank): redirect the customer to the "PageUrl" field.
     */
    public function createPaymentPage(PaymentRequest $request): ApiResult
    {
        return $this->knownClientOnly($request, function (PaymentRequest $request): ApiResult {
            return $this->sendPaymentPage($request);
        });
    }

    private function sendPaymentPage(PaymentRequest $request): ApiResult
    {
        $page = (new Entities\PaymentPageTransaction())
            ->setOperationType($request->operationType)
            ->setSaveCard($request->saveCard && $request->operationType === PaymentRequest::CARD ? 'yes' : 'no')
            ->setReturnMethod('POST')
            ->setSendEmail('no');
        if ($request->cancelUrl) {
            $page->setCancelUrl($request->cancelUrl);
        }
        $this->fill($page, $request);
        $page->setCustomer($this->customer($request));

        return $this->execute(new Requests\PaymentPage(), $page);
    }

    /**
     * Drop-in session: give the "Token" field to EasyDropin.init() in the checkout page.
     *
     * @param string[] $providers card, applepay, googlepay
     */
    public function createDropinSession(PaymentRequest $request, array $providers): ApiResult
    {
        return $this->knownClientOnly($request, function (PaymentRequest $request) use ($providers): ApiResult {
            return $this->sendDropinSession($request, $providers);
        });
    }

    /**
     * @param string[] $providers
     */
    private function sendDropinSession(PaymentRequest $request, array $providers): ApiResult
    {
        $session = (new Entities\DropinSessionTransaction())->setProviders(implode(',', $providers));
        $this->fill($session, $request);
        $session->setReturnMethod('POST');
        foreach ($this->customerFields($request) as $field => $value) {
            $session->{'set' . $field}($value);
        }

        return $this->execute(new Requests\DropinSession(), $session);
    }

    /**
     * Payment with a saved card. The result may ask for 3DS: redirect to "3DSecureUrl" when present.
     */
    public function oneClick(PaymentRequest $request, string $alias, string $cvv = ''): ApiResult
    {
        $transaction = (new Entities\OneClickTransaction())
            ->setAlias($alias)
            ->setClientId((string) $request->clientId)
            ->setClientIp($request->clientIp)
            ->setReturnUrl($request->returnUrl)
            ->setReturnMethod('POST')
            ->setOrderId($request->orderReference)
            ->setAmount($request->amountCents)
            ->setLanguage($request->language);
        if ($cvv !== '') {
            $transaction->setCardCVV($cvv);
        }
        if ($request->description) {
            $transaction->setDescription($request->description);
        }
        if ($request->userAgent) {
            $transaction->setUserAgent($request->userAgent);
        }
        $this->applyPlan($transaction, $request);

        return $this->execute(new Requests\OneClickPayment(), $transaction);
    }

    /**
     * Current state of a transaction, as a trusted event (server-to-server, signed response).
     */
    public function status(string $tid): ?Event
    {
        return $this->readStatus((new Entities\PaymentStatus())->setTid($tid));
    }

    /**
     * Last transaction of a payment page or Drop-in session.
     */
    public function statusOfRequest(string $requestId): ?Event
    {
        return $this->readStatus((new Entities\PaymentStatus())->setRequestId($requestId));
    }

    private function readStatus(Entities\PaymentStatus $query): ?Event
    {
        $result = $this->execute(new Requests\PaymentStatus(), $query);

        return $result->success && $result->get('Tid') ? Event::fromArray($result->data) : null;
    }

    public function refund(string $tid, int $amountCents, string $reason = ''): ApiResult
    {
        $refund = (new Entities\Refund())->setTid($tid)->setAmount($amountCents);
        if ($reason !== '') {
            $refund->setReason(mb_substr($reason, 0, 255));
        }

        return $this->execute(new Requests\PaymentRefund(), $refund);
    }

    /**
     * Cancels a transaction, or stops the installment plan / rebill started by it.
     */
    public function cancel(string $tid): ApiResult
    {
        return $this->execute(new Requests\Cancellation(), (new Entities\Cancellation())->setTid($tid));
    }

    /**
     * @return array<int, array{alias: string, number: string, month: string, year: string, type: string}>
     */
    public function savedCards(string $clientId): array
    {
        if ($clientId === '') {
            return [];
        }
        $this->configure();
        $response = (new Requests\CreditCardsList())->execute((new Entities\CreditCardsList())->setClientId($clientId));
        if (!$response->isSuccess() || !$response->getContent()) {
            return [];
        }

        $cards = [];
        foreach ((array) $response->getContent()->getCreditCards() as $card) {
            if (!$card instanceof Entities\CreditCard || !$card->getAlias()) {
                continue;
            }
            $cards[] = [
                'alias' => (string) $card->getAlias(),
                'number' => (string) $card->getCardNumber(),
                'month' => (string) $card->getCardMonth(),
                'year' => (string) $card->getCardYear(),
                'type' => (string) $card->getCardType(),
            ];
        }

        return $cards;
    }

    protected function configure(): void
    {
        Services::getInstance()
            ->provideAPIKey($this->apiKey)
            ->setEnvironment($this->settings->environment)
            ->setRequestTimeout($this->settings->timeout)
            ->setCaBundle($this->settings->caBundle)
            ->setDebug(false);
        if ($this->settings->apiUrl) {
            Services::getInstance()->setUrl(rtrim($this->settings->apiUrl, '/'));
        }
    }

    /**
     * A ClientId kept from another environment (sandbox then live) or account is refused with code 179:
     * the page is asked again without it, nothing is charged at this step.
     *
     * @param callable(PaymentRequest): ApiResult $send
     */
    private function knownClientOnly(PaymentRequest $request, callable $send): ApiResult
    {
        $result = $send($request);
        if ($result->success || (string) $result->errorCode !== self::UNKNOWN_CLIENT || (string) $request->clientId === '') {
            return $result;
        }
        $retry = clone $request;
        $retry->clientId = null;

        return $send($retry);
    }

    protected function execute(Requests\Request $request, Entities\Entity $entity): ApiResult
    {
        if (!$this->isConfigured()) {
            return new ApiResult(false, [], 'config', 'API key not configured');
        }
        $this->configure();
        /** @var StandardResponse $response */
        $response = $request->execute($entity);
        $content = $response->getContent();
        $data = $content instanceof Entities\Entity
            ? array_merge($content->getResponseFields(), $content->toArray())
            : [];

        if ($response->isSuccess()) {
            return new ApiResult(true, $data);
        }

        $code = $response->getErrorCode();

        return new ApiResult(false, $data, $code, (string) $response->getErrorMessage(), $code === null || $code === '');
    }

    /**
     * @param Entities\Entity $entity
     */
    private function fill($entity, PaymentRequest $request): void
    {
        $entity->setAmount($request->amountCents)
            ->setOrderId($request->orderReference)
            ->setClientIp($request->clientIp)
            ->setReturnUrl($request->returnUrl)
            ->setLanguage($request->language);
        if ($request->description) {
            $entity->setDescription($request->description);
        }
        if ($request->userAgent && method_exists($entity, 'setUserAgent')) {
            $entity->setUserAgent($request->userAgent);
        }
        $this->applyPlan($entity, $request);
    }

    /**
     * @param Entities\Entity $entity
     */
    private function applyPlan($entity, PaymentRequest $request): void
    {
        $plan = $request->plan;
        if ($plan->type() === Plan::INSTALLMENTS) {
            $entity->setMultiplePayments('yes')
                ->setMultiplePaymentsRepeat($plan->count())
                ->setRecurrence($plan->recurrence());
        } elseif ($plan->type() === Plan::REBILL) {
            $entity->setRebill('yes')->setRecurrence($plan->recurrence());
        }
        if (!$plan->isSingle() && $plan->downPaymentCents() !== null) {
            $entity->setDownPayment($plan->downPaymentCents());
        }
    }

    private function customer(PaymentRequest $request): Entities\Customer
    {
        $customer = new Entities\Customer();
        foreach ($this->customerFields($request) as $field => $value) {
            $customer->{'set' . $field}($value);
        }

        return $customer;
    }

    /**
     * @return array<string, string>
     */
    private function customerFields(PaymentRequest $request): array
    {
        $c = $request->customer;
        [$phone, $callingCode] = Locale::phone($c->get('phone'), $c->get('country'));
        $fields = [
            'Email' => $c->get('email'),
            'Firstname' => $c->get('firstname'),
            'Lastname' => $c->get('lastname'),
            'Address' => $c->get('address'),
            'ZipCode' => $c->get('zipCode'),
            'City' => $c->get('city'),
            'Country' => Locale::country($c->get('country')),
            'Phone' => $phone,
            'CallingCode' => $c->get('callingCode') ?: $callingCode,
            'ClientId' => $request->clientId,
        ];

        return array_filter($fields, static function ($value) {
            return $value !== null && $value !== '';
        });
    }
}
