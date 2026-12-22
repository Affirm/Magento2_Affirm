<?php
/**
 *
 *  * BSD 3-Clause License
 *  *
 *  * Copyright (c) 2018, Affirm
 *  * All rights reserved.
 *  *
 *  * Redistribution and use in source and binary forms, with or without
 *  * modification, are permitted provided that the following conditions are met:
 *  *
 *  *  Redistributions of source code must retain the above copyright notice, this
 *  *   list of conditions and the following disclaimer.
 *  *
 *  *  Redistributions in binary form must reproduce the above copyright notice,
 *  *   this list of conditions and the following disclaimer in the documentation
 *  *   and/or other materials provided with the distribution.
 *  *
 *  *  Neither the name of the copyright holder nor the names of its
 *  *   contributors may be used to endorse or promote products derived from
 *  *   this software without specific prior written permission.
 *  *
 *  * THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS"
 *  * AND ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE
 *  * IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
 *  * DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT HOLDER OR CONTRIBUTORS BE LIABLE
 *  * FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL
 *  * DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR
 *  * SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER
 *  * CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY,
 *  * OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE
 *  * OF THIS SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
 *
 */

namespace Astound\Affirm\Model\Config\Backend;

/**
 * Product Page layout for the Affirm Express Checkout button.
 *
 * @package Astound\Affirm\Model\Config\Backend
 */
class PDPLayout extends AbstractLayout
{
    const STYLE_CHECK_OUT_WITH = 'check_out_with';
    const STYLE_BUY_NOW = 'buy_now';
    const STYLE_LOGO_ONLY = 'logo_only';

    const STYLE_PATH = 'payment/affirm_gateway/express_checkout/pdp_style';

    const DEFAULT_LAYOUT_FILE = 'pdp_layout_buy_now.html';

    /**
     * Default markup file of each style
     */
    const STYLE_FILES = [
        self::STYLE_CHECK_OUT_WITH => 'pdp_layout_check_out_with.html',
        self::STYLE_BUY_NOW => 'pdp_layout_buy_now.html',
        self::STYLE_LOGO_ONLY => 'pdp_layout_logo_only.html',
    ];

    /**
     * Default markup of a style; an unknown or empty style gives the "Buy now" one.
     *
     * @param string|null $style
     * @return string
     * @throws \RuntimeException When the markup file is missing or cannot be read, rather than giving an empty
     *     layout that would save and show as if it were the default
     */
    public static function getDefaultLayout($style = null)
    {
        $file = self::STYLE_FILES[$style] ?? self::DEFAULT_LAYOUT_FILE;
        $path = dirname(__DIR__, 3) . '/etc/express_checkout/' . $file;
        $markup = is_readable($path) ? file_get_contents($path) : false;
        if ($markup === false) {
            throw new \RuntimeException(sprintf('The default product page layout file %s cannot be read.', $file));
        }

        return rtrim($markup);
    }

    /**
     * The default shown in the admin, and the one the saved value is compared with, follows the style being saved
     * with it; with none posted (e.g. the style inherits its value), the style stored for this scope.
     *
     * @return string
     */
    protected function getDefaultLayoutForScope()
    {
        $style = $this->getFieldsetDataValue('pdp_style');
        if (!isset(self::STYLE_FILES[$style])) {
            $style = $this->getValueAtThisScope(self::STYLE_PATH);
        }

        return self::getDefaultLayout($style);
    }
}
