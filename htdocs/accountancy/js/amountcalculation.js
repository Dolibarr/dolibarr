/* Copyright (C) 2027		M4th34					<376397641+M4th34@users.noreply.github.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    htdocs/accountancy/js/amountcalculation.js
 * \ingroup Accountancy (Double entries)
 * \brief   Replace a simple calculation entered into an amount field, like 1200/1.2, by its result.
 *          Used by the input fields with the class "amountcalculation".
 */

jQuery(document).ready(function () {
	var $params = jQuery("#amountcalculationparams");
	if (!$params.length) {
		return;
	}
	var params = JSON.parse($params.text());

	// A sign at the beginning is not a calculation. Same rule as in accountancy/bookkeeping/card.php
	function isCalculation(text) {
		return /[*\/()x×]|.[+-]/i.test(jQuery.trim(text));
	}

	// Return the number written in the text with the separators of the user, or null if it is not a number
	function parseNumber(text) {
		var value = text;
		if (params.thousandseparator === "," || params.thousandseparator === "." || params.thousandseparator === "'") {
			value = value.split(params.thousandseparator).join("");
		}
		value = value.replace(params.decimalseparator, ".");
		if (params.thousandseparator !== ",") {
			value = value.replace(",", ".");
		}
		return /^(\d+\.?\d*|\.\d+)$/.test(value) ? parseFloat(value) : null;
	}

	// The 3 functions below remove from the array the tokens already used. They return null if the calculation is not valid.
	function calculateSum(tokens) {
		var value = calculateProduct(tokens);
		while (value !== null && (tokens[0] === "+" || tokens[0] === "-")) {
			var operator = tokens.shift();
			var operand = calculateProduct(tokens);
			if (operand === null) {
				return null;
			}
			value = (operator === "+") ? value + operand : value - operand;
		}
		return value;
	}

	function calculateProduct(tokens) {
		var value = calculateOperand(tokens);
		while (value !== null && tokens.length && "*x×/".indexOf(tokens[0]) >= 0) {
			var operator = tokens.shift();
			var operand = calculateOperand(tokens);
			if (operand === null || (operator === "/" && operand === 0)) {
				return null;
			}
			value = (operator === "/") ? value / operand : value * operand;
		}
		return value;
	}

	function calculateOperand(tokens) {
		var token = tokens.shift();
		var value;
		if (token === undefined) {
			return null;
		}
		if (token === "-") {
			value = calculateOperand(tokens);
			return value === null ? null : -value;
		}
		if (token === "(") {
			value = calculateSum(tokens);
			return tokens.shift() === ")" ? value : null;
		}
		return parseNumber(token);
	}

	// Return the result as a text with the format of the user, or null if the calculation is not valid
	function calculate(text) {
		var compact = text.replace(/\s/g, "").toLowerCase();
		var tokens = compact.match(/[\d.,']+|[-+*x×\/()]/g) || [];
		if (tokens.join("") !== compact) {
			return null;
		}
		var value = calculateSum(tokens);
		if (value === null || tokens.length || !isFinite(value)) {
			return null;
		}
		// toPrecision removes the noise of floating numbers, to have 8.06 * 1.25 = 10.075 rounded to 10.08
		var factor = Math.pow(10, params.decimals);
		var rounded = Math.round(parseFloat((Math.abs(value) * factor).toPrecision(15))) / factor;
		return (value < 0 && rounded !== 0 ? "-" : "") + rounded.toFixed(params.decimals).replace(".", params.decimalseparator);
	}

	// Replace the calculation by its result. If it is not valid, the browser shows the message and does not send the form.
	function replaceByResult(field) {
		if (!isCalculation(field.value)) {
			return;
		}
		var result = calculate(field.value);
		if (result === null) {
			field.setCustomValidity(params.errormessage);
			field.reportValidity();
		} else {
			field.value = result;
		}
	}

	jQuery("input.amountcalculation").on("input", function () {
		this.setCustomValidity("");
	}).on("change", function () {
		replaceByResult(this);
	}).on("keydown", function (event) {
		// The first Enter shows the result, the next one sends the form
		if (event.key === "Enter" && isCalculation(this.value)) {
			event.preventDefault();
			replaceByResult(this);
		}
	});
});
