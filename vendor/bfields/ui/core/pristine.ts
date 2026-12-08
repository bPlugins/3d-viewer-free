/**
 * bfields — what counts as "unchanged" for the unsaved-changes check.
 *
 * The store keeps stored bytes, so a switcher that Codestar saved off as ''
 * comes back as '0' once the Toggle has been switched on and off again. Every
 * reader treats those off values alike (7.6), so the dirty check does too. "On"
 * values still compare by bytes: a strict reader takes only '1' as on, so a seeded
 * true or 'yes' turned into '1' is a real change. Saving still sends the store's bytes.
 */

import { identical } from './store';
import type { Field, Section } from './types';

/** The truth table every reader in the plugin already tolerates (7.6). */
export function truthy(value: unknown): boolean {
	if (typeof value === 'boolean') {
		return value;
	}

	if (typeof value === 'number') {
		return value === 1;
	}

	return ['1', 'true', 'yes', 'on'].includes(String(value).toLowerCase());
}

const boolish = (value: unknown): boolean =>
	typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean';

const isRow = (value: unknown): value is Record<string, unknown> =>
	typeof value === 'object' && value !== null && !Array.isArray(value);

/** `identical()`, except a toggle anywhere in the value compares on/off rather than bytes. */
export function sameStored(field: Field | undefined, a: unknown, b: unknown): boolean {
	if (identical(a, b)) {
		return true;
	}

	if (!field) {
		return false;
	}

	if (field.core === 'toggle') {
		return boolish(a) && boolish(b) && !truthy(a) && !truthy(b);
	}

	if (!field.fields?.length) {
		return false;
	}

	const children = new Map(field.fields.map((child) => [child.id, child]));

	// Key order still counts, as in identical(): it is the serialized order.
	const sameRow = (x: unknown, y: unknown): boolean => {
		if (!isRow(x) || !isRow(y)) {
			return false;
		}

		const kx = Object.keys(x);
		const ky = Object.keys(y);

		return (
			kx.length === ky.length &&
			kx.every((key, index) => key === ky[index] && sameStored(children.get(key), x[key], y[key]))
		);
	};

	if (Array.isArray(a) || Array.isArray(b)) {
		return Array.isArray(a) && Array.isArray(b) && a.length === b.length && a.every((row, i) => sameRow(row, b[i]));
	}

	return sameRow(a, b);
}

/** The store's dirty comparison for a screen: each root id judged by its field. */
export function fieldEquality(sections: Section[]): (id: string, a: unknown, b: unknown) => boolean {
	const fields = new Map(sections.flatMap((section) => section.fields).map((field) => [field.id, field]));

	return (id, a, b) => sameStored(fields.get(id), a, b);
}
