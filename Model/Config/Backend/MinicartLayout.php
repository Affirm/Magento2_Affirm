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
 * Mini Shopping Cart layout for the Affirm Express Checkout button.
 *
 * @package Astound\Affirm\Model\Config\Backend
 */
class MinicartLayout extends AbstractLayout
{
    const STYLE_OR_CONTINUE_WITH = 'or_continue_with';
    const STYLE_AS_LOW_AS = 'as_low_as';
    const STYLE_BUY_NOW = 'buy_now';

    const STYLE_PATH = 'payment/affirm_gateway/express_checkout/minicart_style';

    const DEFAULT_LAYOUT_FILE = 'minicart_layout.html';

    /**
     * Default markup file of each style
     */
    const STYLE_FILES = [
        self::STYLE_OR_CONTINUE_WITH => 'minicart_layout.html',
        self::STYLE_AS_LOW_AS => 'minicart_layout_as_low_as.html',
        self::STYLE_BUY_NOW => 'minicart_layout_buy_now.html',
    ];

    /**
     * Default markup of a style; an unknown or empty style gives the first one.
     *
     * @param string|null $style
     * @return string
     */
    public static function getDefaultLayout($style = null)
    {
        $file = self::STYLE_FILES[$style] ?? self::DEFAULT_LAYOUT_FILE;
        $path = dirname(__DIR__, 3) . '/etc/express_checkout/' . $file;

        return rtrim((string)file_get_contents($path));
    }

    /**
     * The default shown in the admin, and the one the saved value is compared with, follows the style being saved
     * with it; with none posted (e.g. the style inherits its value), the style stored for this scope, which is the website's while the admin is loading one.
     *
     * @return string
     */
    protected function getDefaultLayoutForScope()
    {
        $style = $this->getFieldsetDataValue('minicart_style');
        if (!isset(self::STYLE_FILES[$style])) {
            $style = $this->getValueAtThisScope(self::STYLE_PATH);
        }

        return self::getDefaultLayout($style);
    }
}
