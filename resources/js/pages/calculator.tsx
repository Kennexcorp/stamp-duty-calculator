import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { calculate } from '@/actions/App/Http/Controllers/StampDutyController';

// ---------------------------------------------------------------------------
// Types
// ---------------------------------------------------------------------------

type BuyerType = 'standard' | 'first_time_buyer' | 'additional_property';

interface BreakdownRow {
    label: string;
    taxable_amount: number;
    rate: number;
    tax: number;
}

interface CalculationResult {
    total: number;
    effective_rate: number;
    notice: string | null;
    breakdown: BreakdownRow[];
}

interface ValidationErrors {
    price?: string;
    buyerType?: string;
    general?: string;
}

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

function formatCurrency(pounds: number): string {
    return new Intl.NumberFormat('en-GB', {
        style: 'currency',
        currency: 'GBP',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(pounds);
}

function csrfToken(): string {
    return (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content ?? '';
}

// ---------------------------------------------------------------------------
// Calculator page
// ---------------------------------------------------------------------------

const BUYER_TYPES: { value: BuyerType; label: string; description: string }[] = [
    {
        value: 'standard',
        label: 'Standard purchase',
        description: 'Moving home or buying your only residential property',
    },
    {
        value: 'first_time_buyer',
        label: 'First-time buyer',
        description: 'You have never owned a residential property before',
    },
    {
        value: 'additional_property',
        label: 'Additional property',
        description: 'Buying a second home, holiday home, or buy-to-let',
    },
];

export default function Calculator() {
    const [price, setPrice] = useState('');
    const [buyerType, setBuyerType] = useState<BuyerType>('standard');
    const [result, setResult] = useState<CalculationResult | null>(null);
    const [errors, setErrors] = useState<ValidationErrors>({});
    const [loading, setLoading] = useState(false);

    async function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        setErrors({});
        setResult(null);

        // Client-side guard before hitting the server.
        // Parse directly without stripping so negative values remain negative.
        const numericPrice = parseFloat(price);

        if (!price.trim() || isNaN(numericPrice)) {
            setErrors({ price: 'Please enter the purchase price.' });

            return;
        }

        if (numericPrice < 0) {
            setErrors({ price: 'Purchase price cannot be negative.' });

            return;
        }

        if (numericPrice > 100_000_000) {
            setErrors({ price: 'Please enter a purchase price below £100,000,000.' });

            return;
        }

        setLoading(true);

        try {
            const response = await fetch(calculate.url(), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ price: numericPrice, buyerType }),
            });

            if (response.status === 422) {
                const data = await response.json();
                const mapped: ValidationErrors = {};

                if (data.errors?.price) {
                    mapped.price = data.errors.price[0];
                }

                if (data.errors?.buyerType) {
                    mapped.buyerType = data.errors.buyerType[0];
                }

                // Fallback: if no field-level errors were mapped, show a general message.
                if (!mapped.price && !mapped.buyerType) {
                    mapped.general = data.message ?? 'Please check your inputs and try again.';
                }

                setErrors(mapped);

                return;
            }

            if (!response.ok) {
                setErrors({ general: 'Something went wrong. Please try again.' });

                return;
            }

            const data: CalculationResult = await response.json();
            setResult(data);
        } catch {
            setErrors({ general: 'Could not reach the server. Please check your connection.' });
        } finally {
            setLoading(false);
        }
    }

    function handlePriceChange(e: React.ChangeEvent<HTMLInputElement>) {
        setPrice(e.target.value);

        // Clear the previous result when inputs change so the UI never shows
        // a result that corresponds to different inputs.
        if (result) {
            setResult(null);
        }

        if (errors.price) {
            setErrors((prev) => ({ ...prev, price: undefined }));
        }
    }

    function handleBuyerTypeChange(value: BuyerType) {
        setBuyerType(value);

        if (result) {
            setResult(null);
        }
    }

    return (
        <>
            <Head title="Stamp Duty Calculator" />

            <div className="min-h-screen bg-gray-50 dark:bg-gray-950 py-10 px-4">
                <div className="mx-auto max-w-xl">

                    {/* Header */}
                    <div className="mb-8 text-center">
                        <h1 className="text-2xl font-semibold text-gray-900 dark:text-gray-100 tracking-tight">
                            Stamp Duty Calculator
                        </h1>
                        <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Residential property purchases in England
                        </p>
                    </div>

                    {/* Form card */}
                    <div className="rounded-xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 shadow-sm p-6">
                        <form onSubmit={handleSubmit} noValidate>

                            {/* Purchase price */}
                            <div className="mb-6">
                                <label
                                    htmlFor="price"
                                    className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5"
                                >
                                    Purchase price
                                </label>
                                <div className="relative">
                                    <span className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 select-none">
                                        £
                                    </span>
                                    <input
                                        id="price"
                                        type="number"
                                        min="0"
                                        step="1"
                                        value={price}
                                        onChange={handlePriceChange}
                                        placeholder="e.g. 350000"
                                        aria-invalid={!!errors.price}
                                        aria-describedby={errors.price ? 'price-error' : undefined}
                                        className={[
                                            'w-full rounded-md border bg-white dark:bg-gray-800 pl-7 pr-3 py-2 text-sm',
                                            'text-gray-900 dark:text-gray-100 placeholder-gray-400',
                                            'focus:outline-none focus:ring-2 focus:ring-offset-0',
                                            errors.price
                                                ? 'border-red-400 focus:ring-red-300'
                                                : 'border-gray-300 dark:border-gray-700 focus:ring-blue-300',
                                        ].join(' ')}
                                    />
                                </div>
                                {errors.price && (
                                    <p id="price-error" role="alert" className="mt-1.5 text-xs text-red-600 dark:text-red-400">
                                        {errors.price}
                                    </p>
                                )}
                            </div>

                            {/* Buyer type */}
                            <fieldset className="mb-6">
                                <legend className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                    Buyer type
                                </legend>
                                <div className="space-y-2">
                                    {BUYER_TYPES.map(({ value, label, description }) => (
                                        <label
                                            key={value}
                                            className={[
                                                'flex items-start gap-3 rounded-lg border p-3 cursor-pointer transition-colors',
                                                buyerType === value
                                                    ? 'border-blue-400 bg-blue-50 dark:bg-blue-950/40 dark:border-blue-600'
                                                    : 'border-gray-200 dark:border-gray-700 hover:border-gray-300 dark:hover:border-gray-600',
                                            ].join(' ')}
                                        >
                                            <input
                                                type="radio"
                                                name="buyerType"
                                                value={value}
                                                checked={buyerType === value}
                                                onChange={() => handleBuyerTypeChange(value)}
                                                className="mt-0.5 accent-blue-600"
                                            />
                                            <div>
                                                <span className="block text-sm font-medium text-gray-800 dark:text-gray-200">
                                                    {label}
                                                </span>
                                                <span className="block text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                                                    {description}
                                                </span>
                                            </div>
                                        </label>
                                    ))}
                                </div>
                            </fieldset>

                            {/* General error */}
                            {errors.general && (
                                <p role="alert" className="mb-4 rounded-md bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-800 px-3 py-2 text-sm text-red-700 dark:text-red-400">
                                    {errors.general}
                                </p>
                            )}

                            {/* Submit */}
                            <button
                                type="submit"
                                disabled={loading}
                                className="w-full rounded-md bg-gray-900 dark:bg-gray-100 px-4 py-2.5 text-sm font-medium text-white dark:text-gray-900 hover:bg-gray-700 dark:hover:bg-white disabled:opacity-60 transition-colors"
                            >
                                {loading ? 'Calculating…' : 'Calculate stamp duty'}
                            </button>
                        </form>
                    </div>

                    {/* Results card */}
                    {result && (
                        <div className="mt-6 rounded-xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 shadow-sm p-6">
                            {/* Summary */}
                            <div className="mb-6 pb-5 border-b border-gray-100 dark:border-gray-800">
                                <p className="text-sm text-gray-500 dark:text-gray-400 mb-1">Total stamp duty owed</p>
                                <p className="text-3xl font-semibold text-gray-900 dark:text-gray-100">
                                    {formatCurrency(result.total)}
                                </p>
                                <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                    Effective rate:{' '}
                                    <span className="text-gray-700 dark:text-gray-300 font-medium">
                                        {result.effective_rate}%
                                    </span>
                                </p>
                            </div>

                            {/* Notice */}
                            {result.notice && (
                                <div className="mb-5 rounded-md border border-amber-200 bg-amber-50 px-3 py-2.5 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-300">
                                    {result.notice}
                                </div>
                            )}

                            {/* Breakdown */}
                            <div>
                                <h2 className="text-sm font-medium text-gray-700 dark:text-gray-300 mb-3">
                                    How it's calculated
                                </h2>
                                <p className="text-xs text-gray-400 dark:text-gray-500 mb-3">
                                    Stamp duty is calculated in bands — each slice of the purchase price is taxed at the rate for that slice, not the whole amount.
                                </p>

                                <div className="overflow-hidden rounded-lg border border-gray-100 dark:border-gray-800">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="bg-gray-50 dark:bg-gray-800/60">
                                                <th className="px-3 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 w-1/2">
                                                    Price band
                                                </th>
                                                <th className="px-3 py-2 text-right text-xs font-medium text-gray-500 dark:text-gray-400">
                                                    Amount in band
                                                </th>
                                                <th className="px-3 py-2 text-right text-xs font-medium text-gray-500 dark:text-gray-400">
                                                    Rate
                                                </th>
                                                <th className="px-3 py-2 text-right text-xs font-medium text-gray-500 dark:text-gray-400">
                                                    Tax
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {result.breakdown.map((row, index) => (
                                                <tr
                                                    key={index}
                                                    className="border-t border-gray-100 dark:border-gray-800"
                                                >
                                                    <td className="px-3 py-2.5 text-gray-700 dark:text-gray-300">
                                                        {row.label}
                                                    </td>
                                                    <td className="px-3 py-2.5 text-right text-gray-600 dark:text-gray-400 tabular-nums">
                                                        {formatCurrency(row.taxable_amount)}
                                                    </td>
                                                    <td className="px-3 py-2.5 text-right text-gray-600 dark:text-gray-400 tabular-nums">
                                                        {row.rate}%
                                                    </td>
                                                    <td className={[
                                                        'px-3 py-2.5 text-right font-medium tabular-nums',
                                                        row.tax > 0
                                                            ? 'text-gray-900 dark:text-gray-100'
                                                            : 'text-gray-400 dark:text-gray-500',
                                                    ].join(' ')}>
                                                        {formatCurrency(row.tax)}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                        <tfoot>
                                            <tr className="border-t-2 border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/60">
                                                <td colSpan={3} className="px-3 py-2.5 text-sm font-medium text-gray-700 dark:text-gray-300">
                                                    Total
                                                </td>
                                                <td className="px-3 py-2.5 text-right text-sm font-semibold text-gray-900 dark:text-gray-100 tabular-nums">
                                                    {formatCurrency(result.total)}
                                                </td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>

                                {result.total === 0 && (
                                    <p className="mt-3 text-xs text-gray-500 dark:text-gray-400">
                                        No stamp duty is payable on this purchase.
                                    </p>
                                )}
                            </div>
                        </div>
                    )}

                    {/* Footer note */}
                    <p className="mt-6 text-center text-xs text-gray-400 dark:text-gray-500">
                        Based on HMRC rates effective 1 April 2025. Standard residential rates for England only.
                        Does not cover non-resident surcharge, linked transactions, or leasehold rent.
                    </p>
                </div>
            </div>
        </>
    );
}
