<?php

namespace Acoriss\PaymentGateway;

/**
 * This file documents array shapes used by the SDK. These are not enforced at runtime, but provided
 * for IDE assistance via PHPDoc. You can choose to create DTO classes later if stricter typing is desired.
 */
final class Types
{
    /**
     * Client configuration shape
     * @phpstan-type Config array{
     *   apiKey:string,
     *   apiSecret?:string,
     *   environment?:string,
     *   baseUrl?:string,
     *   signer?:\Acoriss\PaymentGateway\Signer\SignerInterface,
     *   timeout?:float,
     *   httpClient?:\GuzzleHttp\Client,
     *   logger?:\Psr\Log\LoggerInterface,
     *   verify?:bool|string
     * }
     *
     * Customer information
     * @phpstan-type CustomerInfo array{email:string,name:string,phone?:string}
     *
     * Service/product item
     * @phpstan-type ServiceItem array{name:string,price:int|float,description?:string,quantity?:int}
     *
     * Payment session request payload, in redirect mode (default). Amounts are in currency units (5000 is 5,000 USD).
     * transactionId is unique and at most 50 characters. The URLs must be public.
     * @phpstan-type PaymentSessionRequest array{
     *   amount:int|float,
     *   currency:string,
     *   customer:CustomerInfo,
     *   description?:string,
     *   callbackUrl:string,
     *   cancelUrl:string,
     *   successUrl:string,
     *   transactionId:string,
     *   serviceId?: string,
     *   services?:list<ServiceItem>,
     *   ...
     * }
     *
     * Who to charge in direct mode. phoneNumber is DR Congo only, e.g. "+243812345678". providerId
     * comes from getProviders(): IDs can change, never hardcode or store them.
     * @phpstan-type MobileMoney array{phoneNumber:string,providerId:string}
     *
     * Direct session request payload: the mobile money prompt is sent to the customer's phone.
     * @phpstan-type DirectSessionRequest array{
     *   mode:'direct',
     *   mobileMoney:MobileMoney,
     *   amount:int|float,
     *   currency:string,
     *   customer:CustomerInfo,
     *   description?:string,
     *   callbackUrl:string,
     *   cancelUrl?:string,
     *   successUrl?:string,
     *   transactionId:string,
     *   serviceId?: string,
     *   services?:list<ServiceItem>,
     *   ...
     * }
     *
     * Customer information in API responses
     * @phpstan-type PaymentCustomer array{email:string|null,name:string|null,phone:string|null}
     *
     * Payment session API response. In direct mode, checkoutUrl is null and status is set.
     * @phpstan-type PaymentSessionResponse array{
     *   id:string,
     *   mode?:'redirect'|'direct',
     *   status?:string,
     *   amount:int|float,
     *   currency:string,
     *   description:string|null,
     *   checkoutUrl:string|null,
     *   customer:PaymentCustomer,
     *   createdAt:string,
     *   serviceId:string|null
     * }
     *
     * Payment service from API
     * @phpstan-type PaymentService array{
     *   id:string,
     *   name:string,
     *   description:string|null,
     *   quantity:int|null,
     *   price:int|float|null,
     *   currency:string|null,
     *   sessionId:string,
     *   createdAt:string
     * }
     *
     * Payment retrieval API response. status is usually P, S or C, or F for a refused
     * direct payment. Other gateway codes are passed through: treat them as not paid.
     * @phpstan-type RetrievePaymentResponse array{
     *   id:string,
     *   mode?:'redirect'|'direct',
     *   amount:int|float,
     *   currency:string,
     *   description:string|null,
     *   transactionId:string,
     *   customer:PaymentCustomer,
     *   createdAt:string,
     *   expired:bool,
     *   services:list<PaymentService>,
     *   status:string,
     *   serviceId:string|null
     * }
     */
}
