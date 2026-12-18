/**
 * bfields — `slider` (and the dispatch for `number` / `spinner`).
 *
 * Ported from 3d-viewer-new-ui `controls.jsx` → `Slider`: a 350px track that
 * fills blue up to the thumb via the `--bfields-range-pct` custom property,
 * with the current value in a bordered number box beside it that can be
 * typed in (clamped to min/max on blur).
 *
 * `number` and `spinner` render ./NumberInput.tsx: the number box and the
 * stepper.
 *
 * All three types STORE STRINGS ("30", "1"), not numbers (3.1). Parsing to a
 * number and writing it back would change the stored bytes on every save, so
 * the value stays a string throughout and only the input element sees a number.
 */

import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { FieldComponentProps } from '../core/registry';
import NumberInput from './NumberInput';

export default function NumberField(props: FieldComponentProps) {
	if (props.field.props.presentation !== 'slider') {
		return <NumberInput {...props} />;
	}

	return <Slider {...props} />;
}

function Slider({ field, value, onChange, id }: FieldComponentProps) {
	const { min, max, step } = field.props;
	// What the readout shows while it is being typed in; null otherwise.
	const [draft, setDraft] = useState<string | null>(null);

	const text = typeof value === 'string' ? value : String(value ?? '');
	const lo = Number(min ?? 0);
	const hi = Number(max ?? 100);
	const current = text === '' ? lo : Number(text);
	const pct = hi > lo ? ((current - lo) / (hi - lo)) * 100 : 0;
	const decimals = (String(step ?? 1).split('.')[1] ?? '').length;

	const inRange = (typed: string): boolean => {
		const n = Number(typed);
		return typed.trim() !== '' && Number.isFinite(n) && n >= lo && n <= hi;
	};

	// On blur or Enter: clamp to the range and snap to the step; blank or junk reverts.
	const commit = (): void => {
		if (draft === null) {
			return;
		}
		const n = Number(draft);
		setDraft(null);
		if (draft.trim() === '' || !Number.isFinite(n)) {
			return;
		}
		// Snap to the step from min, as the range input does (2.55 → 2.6, not toFixed's binary 2.5).
		const size = Number(step ?? 1) || 1;
		const steps = Math.round(Number(((Math.min(hi, Math.max(lo, n)) - lo) / size).toFixed(6)));
		const next = String(Number(Math.min(hi, lo + steps * size).toFixed(decimals)));
		if (next !== text) {
			onChange(next);
		}
	};

	return (
		<div className="bfields-slider">
			<input
				id={id}
				type="range"
				value={Number.isNaN(current) ? lo : current}
				min={lo}
				max={hi}
				step={step ?? 1}
				aria-label={field.title || undefined}
				style={{ '--bfields-range-pct': `${Math.max(0, Math.min(100, pct))}%` } as React.CSSProperties}
				onChange={(event) => {
					setDraft(null);
					onChange(event.target.value);
				}}
			/>
			<input
				type="number"
				// No form owner: an old stored value off min/max/step must not block the host form's submit.
				form="bfields-no-form"
				className="bfields-slider__value"
				value={draft ?? text}
				min={lo}
				max={hi}
				step={step ?? 1}
				inputMode="decimal"
				/* translators: %s: field title, e.g. "Exposure". */
				aria-label={field.title ? sprintf(__('%s value', 'bfields'), field.title) : __('Value', 'bfields')}
				onChange={(event) => {
					const typed = event.target.value;
					setDraft(typed);
					// Values inside the range apply as they are typed, so the preview follows.
					if (inRange(typed) && typed !== text) {
						onChange(typed);
					}
				}}
				onBlur={commit}
				onKeyDown={(event) => {
					if (event.key === 'Enter') {
						event.preventDefault();
						commit();
					}
					if (event.key === 'Escape') {
						setDraft(null);
					}
				}}
			/>
		</div>
	);
}
