<style<?= style_nonce_attr() ?>>
    .google-calculator-display {
        font-size: 24px;
        background-color: #f1f3f4;
    }

    .google-calculator-row {
        display: flex;
        justify-content: space-between;
    }

    .google-calculator-button {
        width: 33%;
        font-size: 18px;
        background-color: #f1f3f4;
        text-align: center;
    }

    .google-calculator-button:hover {
        background-color: #d4d6d7;
    }
</style>
<div class="container mt-5" data-simple-calculator>
    <div class="row">
        <div class="col-md-6 offset-md-3">
            <input type="text" id="display" class="form-control mb-3 google-calculator-display" disabled>
            <div id="calculatorButtons">
                <!-- Number Buttons -->
                <div class="btn-group mb-2 google-calculator-row">
                    <button type="button" class="btn btn-light google-calculator-button" data-calculator-key="7">7</button>
                    <button type="button" class="btn btn-light google-calculator-button" data-calculator-key="8">8</button>
                    <button type="button" class="btn btn-light google-calculator-button" data-calculator-key="9">9</button>
                </div>
                <div class="btn-group mb-2 google-calculator-row">
                    <button type="button" class="btn btn-light google-calculator-button" data-calculator-key="4">4</button>
                    <button type="button" class="btn btn-light google-calculator-button" data-calculator-key="5">5</button>
                    <button type="button" class="btn btn-light google-calculator-button" data-calculator-key="6">6</button>
                </div>
                <div class="btn-group mb-2 google-calculator-row">
                    <button type="button" class="btn btn-light google-calculator-button" data-calculator-key="1">1</button>
                    <button type="button" class="btn btn-light google-calculator-button" data-calculator-key="2">2</button>
                    <button type="button" class="btn btn-light google-calculator-button" data-calculator-key="3">3</button>
                </div>
                <div class="btn-group mb-2 google-calculator-row">
                    <button type="button" class="btn btn-light google-calculator-button" data-calculator-key="0">0</button>
                    <button type="button" class="btn btn-light google-calculator-button" data-calculator-key=".">.</button>
                    <button type="button" class="btn btn-primary google-calculator-button" data-calculator-key="=">=</button>
                </div>
                <!-- Operator Buttons -->
                <div class="btn-group mb-2 google-calculator-row">
                    <button type="button" class="btn btn-light google-calculator-button" data-calculator-key="+">+</button>
                    <button type="button" class="btn btn-light google-calculator-button" data-calculator-key="-">-</button>
                    <button type="button" class="btn btn-light google-calculator-button" data-calculator-key="*">*</button>
                    <button type="button" class="btn btn-light google-calculator-button" data-calculator-key="/">/</button>
                </div>
                <!-- Special Buttons -->
                <div class="btn-group mb-2 google-calculator-row">
                    <button type="button" class="btn btn-light google-calculator-button" data-calculator-key="C">C</button>
                </div>
            </div>
            <div id="result" class="mt-3" role="status" aria-live="polite"></div>
        </div>
    </div>
</div>
<script<?= script_nonce_attr() ?>>
(function () {
    const root = document.currentScript?.previousElementSibling;
    if (!root || !root.matches('[data-simple-calculator]')) return;

    const keypad = root.querySelector('#calculatorButtons');
    const display = root.querySelector('#display');
    const output = root.querySelector('#result');
    if (!keypad || !display || !output) return;

    let displayValue = '';

    // A bounded arithmetic grammar, never executable JavaScript.
    function calculate(expression) {
        if (!expression || expression.length > 128) throw new Error('Invalid expression');
        let position = 0;

        function number() {
            let sign = 1;
            if (expression[position] === '-' || expression[position] === '+') {
                sign = expression[position++] === '-' ? -1 : 1;
            }
            const match = /^(?:\d+(?:\.\d*)?|\.\d+)/.exec(expression.slice(position));
            if (!match) throw new Error('Invalid number');
            position += match[0].length;
            return sign * Number(match[0]);
        }

        function term() {
            let value = number();
            while (expression[position] === '*' || expression[position] === '/') {
                const operator = expression[position++];
                const next = number();
                if (operator === '/' && next === 0) throw new Error('Division by zero');
                value = operator === '*' ? value * next : value / next;
                if (!Number.isFinite(value)) throw new Error('Invalid result');
            }
            return value;
        }

        let value = term();
        while (expression[position] === '+' || expression[position] === '-') {
            const operator = expression[position++];
            const next = term();
            value = operator === '+' ? value + next : value - next;
            if (!Number.isFinite(value)) throw new Error('Invalid result');
        }
        if (position !== expression.length || !Number.isFinite(value)) {
            throw new Error('Invalid expression');
        }
        return value;
    }

    function performCalculation() {
        try {
            let result;
            const type = root.querySelector('#calculatorType')?.value ?? 'keypad';

            if (type === 'keypad') {
                result = calculate(displayValue);
            } else if (type === 'basic') {
                const num1 = parseFloat(root.querySelector('#num1').value);
                const num2 = parseFloat(root.querySelector('#num2').value);
                // Legacy two-input mode permits exactly one binary operator.
                if (!['+', '-', '*', '/'].includes(displayValue) ||
                    !Number.isFinite(num1) || !Number.isFinite(num2)) {
                    throw new Error('Invalid operands');
                }
                switch (displayValue) {
                    case '+': result = num1 + num2; break;
                    case '-': result = num1 - num2; break;
                    case '*': result = num1 * num2; break;
                    case '/': result = num1 / num2; break;
                }
                } else if (type === 'mortgage') {
                    const principal = parseFloat(root.querySelector('#principal').value);
                    const rate = parseFloat(root.querySelector('#rate').value) / 100 / 12;
                    const term = parseFloat(root.querySelector('#term').value) * 12;
                    result = principal * rate * Math.pow((1 + rate), term) / (Math.pow((1 + rate), term) - 1);
                } else if (type === 'investment') {
                    const initial = parseFloat(root.querySelector('#initial').value);
                    const monthly = parseFloat(root.querySelector('#monthly').value);
                    const rate = parseFloat(root.querySelector('#rate').value) / 100 / 12;
                    result = initial * Math.pow((1 + rate), 360) + monthly * ((Math.pow((1 + rate), 360) - 1) / rate);
                } else if (type === 'retirement') {
                    const age = parseFloat(root.querySelector('#age').value);
                    const retirementAge = parseFloat(root.querySelector('#retirementAge').value);
                    const annualIncome = parseFloat(root.querySelector('#annualIncome').value);
                    result = annualIncome / 0.04; // 4% Safe Withdrawal Rate
                } else if (type === 'budget') {
                    const income = parseFloat(root.querySelector('#income').value);
                    const expenses = parseFloat(root.querySelector('#expenses').value);
                    result = income - expenses;
                } else if (type === 'loan') {
                    const loanAmount = parseFloat(root.querySelector('#loanAmount').value);
                    const loanRate = parseFloat(root.querySelector('#loanRate').value) / 100 / 12;
                    const loanTerm = parseFloat(root.querySelector('#loanTerm').value);
                    result = loanAmount * loanRate / (1 - Math.pow(1 + loanRate, -loanTerm));
                } else if (type === 'compound') {
                    const principal = parseFloat(root.querySelector('#principal').value);
                    const compoundRate = parseFloat(root.querySelector('#compoundRate').value) / 100;
                    const compoundYears = parseFloat(root.querySelector('#compoundYears').value);
                    result = principal * Math.pow((1 + compoundRate), compoundYears);
                } else if (type === 'savings') {
                    const savingsGoal = parseFloat(root.querySelector('#savingsGoal').value);
                    const savingsRate = parseFloat(root.querySelector('#savingsRate').value) / 100;
                    result = savingsGoal / (1 + savingsRate);
                } else if (type === 'debt') {
                    const totalDebt = parseFloat(root.querySelector('#totalDebt').value);
                    const totalIncome = parseFloat(root.querySelector('#totalIncome').value);
                    result = (totalDebt / totalIncome) * 100;
                }

            if (!Number.isFinite(result)) throw new Error('Invalid result');
            output.textContent = 'Result: ' + result.toFixed(2);
        } catch {
            output.textContent = 'Invalid calculation';
        }
    }

    keypad.addEventListener('click', function (event) {
        const button = event.target.closest?.('button[data-calculator-key]');
        if (!button || !keypad.contains(button)) return;
        const key = button.dataset.calculatorKey;

        if (key === 'C') {
            displayValue = '';
            display.value = '';
            output.textContent = '';
        } else if (key === '=') {
            performCalculation();
        } else if (/^[0-9.+*/-]$/.test(key || '') && displayValue.length < 128) {
            displayValue += key;
            display.value = displayValue;
            output.textContent = '';
        }
    });
})();
</script>
