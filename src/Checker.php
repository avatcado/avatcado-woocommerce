<?php

declare(strict_types=1);

namespace Avatcado\WooCommerce;

use Avatcado\Client;
use Avatcado\Exception\AuthenticationException;
use Avatcado\Exception\AvatcadoException;
use Avatcado\Exception\ForbiddenException;
use Avatcado\Exception\ValidationException;
use Avatcado\FormatStatus;
use Avatcado\RegistrationStatus;
use Avatcado\VatFormat;

final readonly class Checker
{
    /** @param \Closure(): ?Client $client */
    public function __construct(
        public Configuration $config,
        private \Closure $client,
        private bool $simulation = false
    ) {
    }

    public static function normalize(#[\SensitiveParameter] mixed $input): string
    {
        if ($input === null || (is_string($input) && trim($input) === '')) {
            return '';
        }
        // A sentinel keeps malformed values distinct from an omitted optional field.
        if (!is_string($input) || strlen($input) > 64) {
            return '!';
        }
        $number = VatFormat::normalize($input);
        // The native fields can be sanitized more than once. Reject repeated suffixes.
        if (preg_match('/(?:MWST|TVA|IVA|MVA)\z/', $number)) {
            return '!';
        }
        return preg_match('/\A[A-Z0-9]{1,32}\z/', $number) ? $number : '!';
    }

    public function local(#[\SensitiveParameter] mixed $value): Outcome
    {
        $number = self::normalize($value);
        if (!$this->config->enabled || $number === '') {
            return Outcome::Absent;
        }
        return match (VatFormat::check($number)) {
            FormatStatus::Recognized => Outcome::FormatOnly,
            FormatStatus::Malformed => Outcome::Malformed,
            FormatStatus::Unsupported => Outcome::Unsupported,
        };
    }

    public function check(#[\SensitiveParameter] mixed $value): Outcome
    {
        $local = $this->local($value);
        if (!$this->config->remote || $local !== Outcome::FormatOnly) {
            return $local;
        }
        $number = self::normalize($value);
        try {
            $client = ($this->client)();
            if ($client === null) {
                return Outcome::Configuration;
            }
            $result = $client->vat->validate($number);
        } catch (AuthenticationException | ForbiddenException) {
            return Outcome::Configuration;
        } catch (ValidationException $error) {
            if ($this->simulation) {
                return Outcome::Simulation;
            }
            return $error->statusCode === 422 && $error->errorCode === 'invalid_vat_format'
                ? Outcome::Malformed
                : Outcome::Unavailable;
        } catch (AvatcadoException) {
            return Outcome::Unavailable;
        }

        if ($this->simulation) {
            return Outcome::Simulation;
        }
        return match ($client->registrationStatus($number, $result)) {
            RegistrationStatus::Registered => Outcome::Registered,
            RegistrationStatus::Unregistered => Outcome::Negative,
            RegistrationStatus::Simulated => Outcome::Simulation,
            RegistrationStatus::Review => Outcome::Review,
        };
    }
}
