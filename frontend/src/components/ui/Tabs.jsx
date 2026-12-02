import { useState } from 'react';
import { cn } from '@/lib/cn';

/**
 * Navigasi tab garis bawah/kotak tajam (rounded-none) mendukung mode controlled & uncontrolled.
 */
export default function Tabs({
  tabs = [],
  activeTab: controlledTab,
  defaultTab,
  onChange,
  variant = 'underline', // 'underline' | 'boxed'
  className = '',
}) {
  const [internalTab, setInternalTab] = useState(() => defaultTab || tabs[0]?.key || '');
  const activeKey = controlledTab !== undefined ? controlledTab : internalTab;

  const handleSelect = (key) => {
    if (controlledTab === undefined) {
      setInternalTab(key);
    }
    onChange?.(key);
  };

  const activeItem = tabs.find((t) => t.key === activeKey);

  return (
    <div className={cn('space-y-4', className)}>
      <div
        className={cn(
          'flex flex-wrap items-center',
          variant === 'underline'
            ? 'border-b border-slate-200 gap-1'
            : 'border border-slate-200 bg-slate-50 p-1 gap-1 w-fit'
        )}
      >
        {tabs.map((tab) => {
          const isActive = tab.key === activeKey;
          return (
            <button
              key={tab.key}
              type="button"
              disabled={tab.disabled}
              onClick={() => !tab.disabled && handleSelect(tab.key)}
              className={cn(
                'px-3.5 py-2 text-xs font-bold rounded-none transition-colors duration-150 inline-flex items-center gap-2 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed',
                variant === 'underline'
                  ? cn(
                      'border-b-2 -mb-px',
                      isActive
                        ? 'border-[#0C8C5E] text-[#0C8C5E] bg-[#0C8C5E]/5'
                        : 'border-transparent text-slate-600 hover:text-slate-900 hover:bg-slate-100'
                    )
                  : isActive
                  ? 'bg-[#0F172A] text-white'
                  : 'text-slate-600 hover:text-slate-900 hover:bg-white'
              )}
            >
              {tab.icon ? <span className="inline-flex shrink-0">{tab.icon}</span> : null}
              <span>{tab.label}</span>
              {tab.badge !== undefined ? (
                <span
                  className={cn(
                    'px-1.5 py-0.5 text-[10px] font-mono tabular-nums',
                    isActive
                      ? variant === 'boxed'
                        ? 'bg-[#0C8C5E] text-white'
                        : 'bg-[#0C8C5E] text-white'
                      : 'bg-slate-200 text-slate-700'
                  )}
                >
                  {tab.badge}
                </span>
              ) : null}
            </button>
          );
        })}
      </div>

      {activeItem?.content ? <div>{activeItem.content}</div> : null}
    </div>
  );
}
