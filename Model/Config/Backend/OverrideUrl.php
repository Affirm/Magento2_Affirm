<?php

namespace Astound\Affirm\Model\Config\Backend;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

/**
 * An optional URL that replaces an Affirm host. Empty is allowed (the default host is used); anything else must be
 * an absolute https URL with a full domain name, so a mistyped or http:// value cannot be saved and the merchant's
 * API keys are not sent over plain http.
 *
 * @package Astound\Affirm\Model\Config\Backend
 */
class OverrideUrl extends Value
{
    /**
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $value = trim((string)$this->getValue());
        if ($value !== '' && !Url::isValidHttpsUrl($value)) {
            throw new LocalizedException(
                __('Please enter a valid URL starting with https://, including a full domain name, or leave it empty.')
            );
        }
        $this->setValue($value);

        return parent::beforeSave();
    }
}
