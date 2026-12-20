<?php

declare(strict_types=1);

namespace Avatcado\WooCommerce;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;

final class Checkout
{
    public const FIELD = 'avatcado/vat-number';
    private const CLASSIC = 'avatcado_vat';

    private ?\SensitiveParameterValue $lastNumber = null;
    private Outcome $lastOutcome = Outcome::Review;

    public function __construct(
        private readonly Checker $checker,
        private readonly Orders $orders
    ) {
    }

    /** @param array<string, array<string, mixed>> $fields
     *  @return array<string, array<string, mixed>>
     */
    public function classicFields(array $fields): array
    {
        $fields['billing'][self::CLASSIC] = [
            'type' => 'text',
            'label' => __('VAT or GST number', 'avatcado-woocommerce'),
            'placeholder' => __('Include the country prefix', 'avatcado-woocommerce'),
            'required' => $this->checker->config->required,
            'class' => ['form-row-wide'],
            'autocomplete' => 'off',
            'maxlength' => 64,
            'priority' => 125,
        ];
        return $fields;
    }

    /** @param array<string, mixed> $posted */
    public function classicValidate(#[\SensitiveParameter] array $posted, \WP_Error $errors): void
    {
        $this->lastNumber = null;
        $number = Checker::normalize($posted[self::CLASSIC] ?? '');
        if ($errors->has_errors()) {
            return;
        }
        $this->lastOutcome = $this->checker->check($number);
        $error = $this->problem($this->lastOutcome);
        if ($error !== null) {
            $errors->add((string) $error->get_error_code(), $error->get_error_message());
            return;
        }
        $this->lastNumber = new \SensitiveParameterValue($number);
    }

    /** @param array<string, mixed> $posted */
    public function classicCreate(\WC_Order $order, #[\SensitiveParameter] array $posted): void
    {
        $number = Checker::normalize($posted[self::CLASSIC] ?? '');
        $outcome = $this->lastNumber?->getValue() === $number ? $this->lastOutcome : Outcome::Review;
        $this->lastNumber = null;
        $this->orders->record($order, $number, $outcome);
    }

    public function blockValidate(#[\SensitiveParameter] mixed $value): ?\WP_Error
    {
        return $this->problem($this->checker->local($value));
    }

    public function blockOrder(\WC_Order $order, #[\SensitiveParameter] \WP_REST_Request $request): void
    {
        if ($request->get_method() !== 'POST') {
            return;
        }
        $fields = $request->get_param('additional_fields');
        $number = Checker::normalize(is_array($fields) ? ($fields[self::FIELD] ?? '') : '');
        $outcome = $this->checker->check($number);
        $error = $this->problem($outcome);
        if ($error !== null) {
            throw new RouteException(
                esc_html((string) $error->get_error_code()),
                esc_html($error->get_error_message()),
                400
            );
        }
        $this->orders->record($order, $number, $outcome);
    }

    private function problem(Outcome $result): ?\WP_Error
    {
        if (!$this->checker->config->blocks($result)) {
            return null;
        }
        $message = match ($result) {
            Outcome::Absent => __('Enter your VAT or GST number.', 'avatcado-woocommerce'),
            Outcome::Negative => __('No active registration was found. Check the number.', 'avatcado-woocommerce'),
            default => __('Check your VAT or GST number and include the country prefix.', 'avatcado-woocommerce'),
        };
        return new \WP_Error('avatcado_' . $result->value, $message);
    }
}
