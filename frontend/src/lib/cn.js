import { clsx } from 'clsx';
import { twMerge } from 'tailwind-merge';

/**
 * Menggabungkan class Tailwind CSS secara aman tanpa konflik utilitas.
 */
export function cn(...inputs) {
  return twMerge(clsx(inputs));
}
