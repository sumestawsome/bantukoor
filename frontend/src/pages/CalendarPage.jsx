import { useCallback, useEffect, useMemo, useState } from 'react';
import {
  AlertTriangle,
  Calendar as CalendarIcon,
  CalendarClock,
  ChevronLeft,
  ChevronRight,
  ExternalLink,
  Flag,
  LayoutGrid,
  List,
  RefreshCw,
  RotateCcw,
  UserCheck,
} from 'lucide-react';
import {
  Alert,
  Badge,
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  EmptyState,
  Heading,
  IconButton,
  Select,
  Skeleton,
  Text,
} from '@/components/ui';
import TaskDetailModal from '../components/tasks/TaskDetailModal';
import { cachedGet } from '../lib/queryCache';

const MONTH_NAMES_ID = [
  'Januari',
  'Februari',
  'Maret',
  'April',
  'Mei',
  'Juni',
  'Juli',
  'Agustus',
  'September',
  'Oktober',
  'November',
  'Desember',
];

const WEEKDAY_LABELS = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

const STATUS_STYLE_MAP = {
  overdue: {
    label: 'Overdue',
    variant: 'danger',
    cellClass: 'border-l-4 border-l-red-600 bg-red-50/70 text-red-950',
  },
  belum_dimulai: {
    label: 'Belum Dimulai',
    variant: 'neutral',
    cellClass: 'border-l-4 border-l-slate-400 bg-slate-50 text-slate-800',
  },
  sedang_dikerjakan: {
    label: 'Sedang Dikerjakan',
    variant: 'secondary',
    cellClass: 'border-l-4 border-l-[#F97316] bg-orange-50/70 text-slate-900',
  },
  menunggu_materi: {
    label: 'Menunggu Materi',
    variant: 'warning',
    cellClass: 'border-l-4 border-l-amber-500 bg-amber-50/70 text-amber-950',
  },
  butuh_bantuan: {
    label: 'Butuh Bantuan',
    variant: 'warning',
    cellClass: 'border-l-4 border-l-amber-600 bg-amber-50/70 text-amber-950',
  },
  stuck: {
    label: 'Stuck',
    variant: 'danger',
    cellClass: 'border-l-4 border-l-red-600 bg-red-50/80 text-red-950',
  },
  menunggu_approval: {
    label: 'Waiting Review',
    variant: 'warning',
    cellClass: 'border-l-4 border-l-amber-500 bg-amber-50/70 text-slate-900',
  },
  perlu_revisi: {
    label: 'Need Revision',
    variant: 'danger',
    cellClass: 'border-l-4 border-l-rose-600 bg-rose-50/70 text-rose-950',
  },
  approved: {
    label: 'Approved',
    variant: 'success',
    cellClass: 'border-l-4 border-l-[#0C8C5E] bg-emerald-50/70 text-emerald-950',
  },
};

const CALENDAR_STATUS_OPTIONS = [
  { value: 'all', label: 'Semua Status' },
  { value: 'overdue', label: 'Overdue (Terlambat)' },
  { value: 'belum_dimulai', label: 'Belum Dimulai' },
  { value: 'sedang_dikerjakan', label: 'Sedang Dikerjakan' },
  { value: 'menunggu_materi', label: 'Menunggu Materi' },
  { value: 'stuck', label: 'Stuck / Kendala' },
  { value: 'menunggu_approval', label: 'Waiting Review' },
  { value: 'perlu_revisi', label: 'Need Revision' },
  { value: 'approved', label: 'Approved' },
];

const CALENDAR_PRIORITY_OPTIONS = [
  { value: 'all', label: 'Semua Prioritas' },
  { value: 'kritis', label: 'Kritis' },
  { value: 'tinggi', label: 'Tinggi' },
  { value: 'sedang', label: 'Sedang' },
  { value: 'rendah', label: 'Rendah' },
];

function formatYmd(year, monthIndex, day) {
  return `${year}-${String(monthIndex + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}

function parseYmdToDate(ymd) {
  const [y, m, d] = ymd.split('-').map(Number);
  return new Date(y, m - 1, d);
}

function addDaysToYmd(ymd, deltaDays) {
  const dt = parseYmdToDate(ymd);
  dt.setDate(dt.getDate() + deltaDays);
  return formatYmd(dt.getFullYear(), dt.getMonth(), dt.getDate());
}

function getTodayWitaYmd() {
  try {
    const formatter = new Intl.DateTimeFormat('en-CA', {
      timeZone: 'Asia/Makassar',
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
    });
    return formatter.format(new Date());
  } catch {
    const now = new Date();
    return formatYmd(now.getFullYear(), now.getMonth(), now.getDate());
  }
}

function getMonthRange(year, month) {
  const start = formatYmd(year, month, 1);
  const lastDay = new Date(year, month + 1, 0).getDate();
  const end = formatYmd(year, month, lastDay);
  return { start, end };
}

function getWeekRange(anchorYmd) {
  const d = parseYmdToDate(anchorYmd);
  const dow = d.getDay();
  const start = addDaysToYmd(anchorYmd, -dow);
  const end = addDaysToYmd(start, 6);
  return { start, end };
}

function resolveTaskSemantic(task) {
  if (task.is_overdue) return STATUS_STYLE_MAP.overdue;
  return STATUS_STYLE_MAP[task.status] || {
    label: String(task.status || '-').replace(/_/g, ' '),
    variant: 'neutral',
    cellClass: 'border-l-4 border-l-slate-400 bg-slate-50 text-slate-800',
  };
}

export default function CalendarPage() {
  const initialToday = getTodayWitaYmd();
  const initialParts = initialToday.split('-').map(Number);

  const [viewMode, setViewMode] = useState('month'); // 'month' | 'week' | 'agenda'
  const [monthCursor, setMonthCursor] = useState({
    year: initialParts[0],
    month: initialParts[1] - 1,
  });
  const [weekAnchorYmd, setWeekAnchorYmd] = useState(initialToday);
  const [selectedDayYmd, setSelectedDayYmd] = useState(initialToday);

  // Filters
  const [eventFilter, setEventFilter] = useState('all');
  const [divisionFilter, setDivisionFilter] = useState('all');
  const [picFilter, setPicFilter] = useState('all');
  const [statusFilter, setStatusFilter] = useState('all');
  const [priorityFilter, setPriorityFilter] = useState('all');

  const [calendarData, setCalendarData] = useState({
    today_wita: initialToday,
    tasks: [],
    events: [],
    no_deadline_tasks: [],
    no_deadline_count: 0,
    filter_options: { events: [], divisions: [], pics: [] },
  });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [reloadNonce, setReloadNonce] = useState(0);
  const [selectedTask, setSelectedTask] = useState(null);

  const activeRange = useMemo(() => {
    if (viewMode === 'week') {
      return getWeekRange(weekAnchorYmd);
    }
    return getMonthRange(monthCursor.year, monthCursor.month);
  }, [viewMode, weekAnchorYmd, monthCursor]);

  const loadCalendar = useCallback(
    (force = false) => {
      const params = {
        start: activeRange.start,
        end: activeRange.end,
      };
      if (eventFilter !== 'all') params.event_id = eventFilter;
      if (divisionFilter !== 'all') params.division_id = divisionFilter;
      if (picFilter !== 'all') params.pic_id = picFilter;
      if (statusFilter !== 'all') params.status = statusFilter;
      if (priorityFilter !== 'all') params.priority = priorityFilter;

      return cachedGet('/calendar', { params, ttlMs: 20000, force });
    },
    [activeRange.start, activeRange.end, eventFilter, divisionFilter, picFilter, statusFilter, priorityFilter]
  );

  useEffect(() => {
    let cancelled = false;
    loadCalendar(reloadNonce > 0)
      .then((res) => {
        if (cancelled) return;
        const payload = res?.data?.data;
        if (payload) {
          setCalendarData(payload);
        }
        setError(null);
      })
      .catch((err) => {
        if (cancelled) return;
        setError(err?.response?.data?.message || 'Gagal memuat jadwal kalender dari server.');
      })
      .finally(() => {
        if (!cancelled) setLoading(false);
      });

    return () => {
      cancelled = true;
    };
  }, [loadCalendar, reloadNonce]);

  const handleGoToday = () => {
    const today = calendarData.today_wita || getTodayWitaYmd();
    const [y, m] = today.split('-').map(Number);
    setMonthCursor({ year: y, month: m - 1 });
    setWeekAnchorYmd(today);
    setSelectedDayYmd(today);
  };

  const handleShiftPeriod = (delta) => {
    if (viewMode === 'week') {
      const nextAnchor = addDaysToYmd(weekAnchorYmd, delta * 7);
      setWeekAnchorYmd(nextAnchor);
      setSelectedDayYmd(nextAnchor);
      const [y, m] = nextAnchor.split('-').map(Number);
      setMonthCursor({ year: y, month: m - 1 });
      return;
    }

    setMonthCursor((prev) => {
      let nextMonth = prev.month + delta;
      let nextYear = prev.year;
      if (nextMonth < 0) {
        nextMonth = 11;
        nextYear -= 1;
      } else if (nextMonth > 11) {
        nextMonth = 0;
        nextYear += 1;
      }
      return { year: nextYear, month: nextMonth };
    });
  };

  const handleResetFilters = () => {
    setEventFilter('all');
    setDivisionFilter('all');
    setPicFilter('all');
    setStatusFilter('all');
    setPriorityFilter('all');
  };

  const tasksByDate = useMemo(() => {
    const map = {};
    (calendarData.tasks || []).forEach((t) => {
      if (!t.deadline_wita_date) return;
      if (!map[t.deadline_wita_date]) map[t.deadline_wita_date] = [];
      map[t.deadline_wita_date].push(t);
    });
    return map;
  }, [calendarData.tasks]);

  const eventsByDate = useMemo(() => {
    const map = {};
    (calendarData.events || []).forEach((ev) => {
      if (!ev.event_date_ymd) return;
      if (!map[ev.event_date_ymd]) map[ev.event_date_ymd] = [];
      map[ev.event_date_ymd].push(ev);
    });
    return map;
  }, [calendarData.events]);

  const monthCells = useMemo(() => {
    const firstDow = new Date(monthCursor.year, monthCursor.month, 1).getDay();
    const daysInMonth = new Date(monthCursor.year, monthCursor.month + 1, 0).getDate();
    const cells = [];
    for (let i = 0; i < firstDow; i += 1) {
      cells.push(null);
    }
    for (let d = 1; d <= daysInMonth; d += 1) {
      cells.push(formatYmd(monthCursor.year, monthCursor.month, d));
    }
    while (cells.length % 7 !== 0) {
      cells.push(null);
    }
    return cells;
  }, [monthCursor]);

  const weekDays = useMemo(() => {
    const range = getWeekRange(weekAnchorYmd);
    const list = [];
    for (let i = 0; i < 7; i += 1) {
      list.push(addDaysToYmd(range.start, i));
    }
    return list;
  }, [weekAnchorYmd]);

  const agendaDates = useMemo(() => {
    const set = new Set([
      ...Object.keys(tasksByDate),
      ...Object.keys(eventsByDate),
    ]);
    return Array.from(set).sort();
  }, [tasksByDate, eventsByDate]);

  const eventOptions = useMemo(
    () => [
      { value: 'all', label: 'Semua Acara' },
      ...(calendarData.filter_options?.events || []).map((ev) => ({
        value: String(ev.id),
        label: ev.name,
      })),
    ],
    [calendarData.filter_options]
  );

  const divisionOptions = useMemo(
    () => [
      { value: 'all', label: 'Semua Divisi' },
      ...(calendarData.filter_options?.divisions || []).map((div) => ({
        value: String(div.id),
        label: div.name,
      })),
    ],
    [calendarData.filter_options]
  );

  const picOptions = useMemo(
    () => [
      { value: 'all', label: 'Semua PIC' },
      ...(calendarData.filter_options?.pics || []).map((p) => ({
        value: String(p.id),
        label: p.name,
      })),
    ],
    [calendarData.filter_options]
  );

  const selectedDayTasks = tasksByDate[selectedDayYmd] || [];
  const selectedDayEvents = eventsByDate[selectedDayYmd] || [];
  const todayWita = calendarData.today_wita || initialToday;
  const hasFilters =
    eventFilter !== 'all' ||
    divisionFilter !== 'all' ||
    picFilter !== 'all' ||
    statusFilter !== 'all' ||
    priorityFilter !== 'all';

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 border-b border-slate-200 pb-5">
        <div>
          <div className="flex items-center gap-2 text-xs font-mono uppercase tracking-wider text-[#0C8C5E] font-bold">
            <CalendarIcon className="size-4" />
            <span>Kalender Operasional WITA (Asia/Makassar)</span>
          </div>
          <Heading level={1} className="mt-1">
            Kalender Jadwal Acara &amp; Tenggat Job Desk
          </Heading>
          <Text variant="muted" className="mt-1 max-w-2xl">
            Pantau tanggal Hari-H acara dan deadline job desk dalam tampilan Bulanan, Mingguan, dan
            Agenda tanpa memuat seluruh database.
          </Text>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <Button
            type="button"
            variant={viewMode === 'month' ? 'black' : 'white'}
            size="sm"
            onClick={() => setViewMode('month')}
            leftIcon={<LayoutGrid className="size-3.5" />}
          >
            Bulan
          </Button>
          <Button
            type="button"
            variant={viewMode === 'week' ? 'black' : 'white'}
            size="sm"
            onClick={() => setViewMode('week')}
            leftIcon={<CalendarClock className="size-3.5" />}
          >
            Minggu
          </Button>
          <Button
            type="button"
            variant={viewMode === 'agenda' ? 'black' : 'white'}
            size="sm"
            onClick={() => setViewMode('agenda')}
            leftIcon={<List className="size-3.5" />}
          >
            Agenda
          </Button>
          <IconButton
            variant="white"
            size="sm"
            icon={<RefreshCw className={`size-3.5 ${loading ? 'animate-spin' : ''}`} />}
            onClick={() => {
              setLoading(true);
              setReloadNonce((n) => n + 1);
            }}
            label="Muat ulang kalender"
          />
        </div>
      </div>

      {/* Filter Bar & Legend */}
      <Card>
        <CardContent className="p-4 space-y-4">
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <Select
              label="Acara"
              value={eventFilter}
              onChange={(e) => setEventFilter(e.target.value)}
              options={eventOptions}
            />
            <Select
              label="Divisi"
              value={divisionFilter}
              onChange={(e) => setDivisionFilter(e.target.value)}
              options={divisionOptions}
            />
            <Select
              label="PIC"
              value={picFilter}
              onChange={(e) => setPicFilter(e.target.value)}
              options={picOptions}
            />
            <Select
              label="Status"
              value={statusFilter}
              onChange={(e) => setStatusFilter(e.target.value)}
              options={CALENDAR_STATUS_OPTIONS}
            />
            <Select
              label="Prioritas"
              value={priorityFilter}
              onChange={(e) => setPriorityFilter(e.target.value)}
              options={CALENDAR_PRIORITY_OPTIONS}
            />
          </div>

          <div className="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-200">
            <div className="flex flex-wrap items-center gap-1.5 text-[10px] font-mono">
              <Badge variant="neutral">Belum Dimulai</Badge>
              <Badge variant="secondary">Sedang Dikerjakan</Badge>
              <Badge variant="warning">Menunggu Materi / Waiting Review</Badge>
              <Badge variant="danger">Stuck / Need Revision / Overdue</Badge>
              <Badge variant="success">Approved</Badge>
            </div>

            {hasFilters && (
              <Button
                type="button"
                variant="white"
                size="sm"
                onClick={handleResetFilters}
                leftIcon={<RotateCcw className="size-3" />}
              >
                Reset Filter
              </Button>
            )}
          </div>
        </CardContent>
      </Card>

      {error && (
        <Alert variant="danger" title="Gagal Memuat Kalender">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <span>{error}</span>
            <Button
              type="button"
              variant="white"
              size="sm"
              onClick={() => {
                setLoading(true);
                setReloadNonce((n) => n + 1);
              }}
            >
              Coba Lagi
            </Button>
          </div>
        </Alert>
      )}

      {/* Periode Bar + Grid Kalender */}
      <Card>
        <CardHeader className="bg-slate-50 flex flex-wrap items-center justify-between gap-3">
          <div className="flex items-center gap-2">
            <IconButton
              variant="white"
              size="sm"
              icon={<ChevronLeft className="size-4" />}
              onClick={() => handleShiftPeriod(-1)}
              label={viewMode === 'week' ? 'Minggu sebelumnya' : 'Bulan sebelumnya'}
            />
            <Heading level={3} className="font-mono uppercase tracking-wider text-sm">
              {viewMode === 'week'
                ? `${activeRange.start} s/d ${activeRange.end}`
                : `${MONTH_NAMES_ID[monthCursor.month]} ${monthCursor.year}`}
            </Heading>
            <IconButton
              variant="white"
              size="sm"
              icon={<ChevronRight className="size-4" />}
              onClick={() => handleShiftPeriod(1)}
              label={viewMode === 'week' ? 'Minggu berikutnya' : 'Bulan berikutnya'}
            />
          </div>

          <div className="flex items-center gap-2">
            <Badge variant="outline" className="font-mono tabular-nums">
              {calendarData.tasks?.length || 0} deadline | {calendarData.events?.length || 0} acara
            </Badge>
            <Button type="button" variant="primary" size="sm" onClick={handleGoToday}>
              Hari Ini
            </Button>
          </div>
        </CardHeader>

        <CardContent className="p-4">
          {loading ? (
            <div className="space-y-3">
              <Skeleton variant="card" className="h-40" />
              <Skeleton variant="card" className="h-40" />
            </div>
          ) : viewMode === 'month' ? (
            <div className="space-y-4">
              <div className="grid grid-cols-7 gap-1 text-center">
                {WEEKDAY_LABELS.map((d) => (
                  <div
                    key={d}
                    className="py-1.5 text-[10px] font-mono font-bold uppercase tracking-wider text-slate-600 bg-slate-100 border border-slate-200"
                  >
                    {d}
                  </div>
                ))}
              </div>

              <div className="grid grid-cols-1 md:grid-cols-7 gap-1">
                {monthCells.map((ymd, idx) => {
                  if (!ymd) {
                    return <div key={`empty-${idx}`} className="hidden md:block min-h-[108px] bg-slate-50/70 border border-slate-100" />;
                  }

                  const dayNum = Number(ymd.slice(8, 10));
                  const dayTasks = tasksByDate[ymd] || [];
                  const dayEvents = eventsByDate[ymd] || [];
                  const isToday = ymd === todayWita;
                  const isSelected = ymd === selectedDayYmd;

                  return (
                    <div
                      key={ymd}
                      className={`min-h-[108px] border p-1.5 flex flex-col gap-1 transition-colors ${
                        isSelected
                          ? 'border-slate-900 bg-white'
                          : isToday
                          ? 'border-[#0C8C5E] bg-emerald-50/20'
                          : 'border-slate-200 bg-white'
                      }`}
                    >
                      <button
                        type="button"
                        onClick={() => setSelectedDayYmd(ymd)}
                        aria-label={`Pilih tanggal ${ymd}, ${dayTasks.length} tugas`}
                        className="flex items-center justify-between w-full text-left focus-visible:outline-2 focus-visible:outline-[#0C8C5E]"
                      >
                        <span
                          className={`text-xs font-mono font-bold tabular-nums px-1.5 py-0.5 ${
                            isToday ? 'bg-[#0C8C5E] text-white' : 'text-slate-800'
                          }`}
                        >
                          {dayNum}
                        </span>
                        {dayTasks.length > 0 && (
                          <span className="text-[10px] font-mono tabular-nums text-slate-500">
                            {dayTasks.length} tgs
                          </span>
                        )}
                      </button>

                      {dayEvents.map((ev) => (
                        <div
                          key={`ev-${ev.id}`}
                          className="px-1.5 py-0.5 bg-[#0C8C5E] text-white text-[10px] font-bold truncate flex items-center gap-1"
                          title={`Acara: ${ev.name}`}
                        >
                          <Flag className="size-2.5 shrink-0" />
                          <span className="truncate">{ev.name}</span>
                        </div>
                      ))}

                      <div className="space-y-1">
                        {dayTasks.slice(0, 3).map((t) => {
                          const sem = resolveTaskSemantic(t);
                          return (
                            <button
                              key={t.id}
                              type="button"
                              onClick={() => setSelectedTask(t)}
                              className={`w-full text-left px-1.5 py-1 border border-slate-200 text-[10px] leading-tight hover:border-slate-900 focus-visible:outline-2 focus-visible:outline-[#0C8C5E] ${sem.cellClass}`}
                            >
                              <div className="font-semibold truncate">
                                #{t.id} {t.name}
                              </div>
                              <div className="font-mono text-[9px] opacity-80 truncate">
                                {sem.label} · {t.deadline_wita_time}
                              </div>
                            </button>
                          );
                        })}
                        {dayTasks.length > 3 && (
                          <button
                            type="button"
                            onClick={() => setSelectedDayYmd(ymd)}
                            className="w-full text-left px-1 text-[10px] font-mono text-[#0C8C5E] font-bold hover:underline"
                          >
                            +{dayTasks.length - 3} tugas lainnya
                          </button>
                        )}
                      </div>
                    </div>
                  );
                })}
              </div>
            </div>
          ) : viewMode === 'week' ? (
            <div className="grid grid-cols-1 md:grid-cols-7 gap-2">
              {weekDays.map((ymd, idx) => {
                const dayTasks = tasksByDate[ymd] || [];
                const dayEvents = eventsByDate[ymd] || [];
                const isToday = ymd === todayWita;

                return (
                  <div
                    key={ymd}
                    className={`border p-2.5 space-y-2 min-h-[220px] ${
                      isToday ? 'border-[#0C8C5E] bg-emerald-50/20' : 'border-slate-200 bg-white'
                    }`}
                  >
                    <div className="flex items-center justify-between border-b border-slate-200 pb-1.5">
                      <span className="text-[11px] font-mono font-bold uppercase text-slate-700">
                        {WEEKDAY_LABELS[idx]}
                      </span>
                      <span
                        className={`text-xs font-mono font-bold tabular-nums px-1.5 py-0.5 ${
                          isToday ? 'bg-[#0C8C5E] text-white' : 'text-slate-900'
                        }`}
                      >
                        {ymd.slice(5)}
                      </span>
                    </div>

                    {dayEvents.map((ev) => (
                      <div
                        key={`wev-${ev.id}`}
                        className="px-2 py-1 bg-[#0C8C5E] text-white text-[11px] font-bold flex items-center gap-1.5"
                      >
                        <Flag className="size-3 shrink-0" />
                        <span className="truncate">{ev.name}</span>
                      </div>
                    ))}

                    {dayTasks.length === 0 && dayEvents.length === 0 ? (
                      <Text variant="muted" className="text-[11px] italic">
                        Kosong
                      </Text>
                    ) : (
                      <div className="space-y-1.5">
                        {dayTasks.map((t) => {
                          const sem = resolveTaskSemantic(t);
                          return (
                            <button
                              key={t.id}
                              type="button"
                              onClick={() => setSelectedTask(t)}
                              className={`w-full text-left p-2 border border-slate-200 hover:border-slate-900 space-y-1 focus-visible:outline-2 focus-visible:outline-[#0C8C5E] ${sem.cellClass}`}
                            >
                              <div className="text-xs font-bold line-clamp-2">
                                #{t.id} {t.name}
                              </div>
                              <div className="flex flex-wrap items-center gap-1 text-[10px] font-mono">
                                <Badge variant={sem.variant}>{sem.label}</Badge>
                                <span>{t.deadline_wita_time}</span>
                              </div>
                              <div className="text-[10px] text-slate-600 truncate">
                                PIC: {t.pic?.name || t.pics?.[0]?.name || '-'}
                              </div>
                            </button>
                          );
                        })}
                      </div>
                    )}
                  </div>
                );
              })}
            </div>
          ) : agendaDates.length === 0 ? (
            <EmptyState
              icon={<CalendarIcon className="size-6" />}
              title="Tidak ada jadwal pada rentang periode ini"
              description="Coba ubah filter atau pindah ke bulan lain untuk melihat jadwal tugas dan acara."
            />
          ) : (
            <div className="space-y-4">
              {agendaDates.map((ymd) => {
                const dayTasks = tasksByDate[ymd] || [];
                const dayEvents = eventsByDate[ymd] || [];
                const isToday = ymd === todayWita;
                return (
                  <div key={ymd} className="border border-slate-200 bg-white">
                    <div
                      className={`px-4 py-2 border-b border-slate-200 flex items-center justify-between ${
                        isToday ? 'bg-emerald-50 text-[#0C8C5E]' : 'bg-slate-50 text-slate-900'
                      }`}
                    >
                      <span className="font-mono text-xs font-bold tabular-nums">
                        {ymd} {isToday ? '(HARI INI)' : ''}
                      </span>
                      <span className="font-mono text-[11px] text-slate-600 tabular-nums">
                        {dayTasks.length} tugas · {dayEvents.length} acara
                      </span>
                    </div>

                    <div className="divide-y divide-slate-100">
                      {dayEvents.map((ev) => (
                        <div
                          key={`aev-${ev.id}`}
                          className="px-4 py-2.5 bg-emerald-50/40 flex flex-wrap items-center justify-between gap-2 text-xs"
                        >
                          <div className="flex items-center gap-2 font-bold text-[#0C8C5E]">
                            <Flag className="size-3.5" />
                            <span>HARI-H ACARA: {ev.name}</span>
                          </div>
                          <Badge variant="success">{ev.status}</Badge>
                        </div>
                      ))}

                      {dayTasks.map((t) => {
                        const sem = resolveTaskSemantic(t);
                        return (
                          <div
                            key={t.id}
                            className="px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 hover:bg-slate-50"
                          >
                            <div className="min-w-0 space-y-1">
                              <div className="flex flex-wrap items-center gap-2">
                                <Badge variant={sem.variant}>{sem.label}</Badge>
                                <span className="font-mono text-[11px] text-slate-500 tabular-nums">
                                  #{t.id} · {t.deadline_wita_time} WITA
                                </span>
                                {t.event?.name && (
                                  <Badge variant="outline">{t.event.name}</Badge>
                                )}
                              </div>
                              <button
                                type="button"
                                onClick={() => setSelectedTask(t)}
                                className="text-left text-xs font-bold text-slate-900 hover:text-[#0C8C5E] hover:underline"
                              >
                                {t.name}
                              </button>
                              <div className="text-[11px] text-slate-600 flex items-center gap-2">
                                <UserCheck className="size-3 text-[#0C8C5E]" />
                                <span>{t.pic?.name || t.pics?.[0]?.name || 'Belum ditugaskan'}</span>
                              </div>
                            </div>

                            <div className="flex items-center gap-2 shrink-0">
                              <Button
                                type="button"
                                variant="white"
                                size="sm"
                                onClick={() => setSelectedTask(t)}
                              >
                                Detail
                              </Button>
                              {t.workspace_url && (
                                <a
                                  href={t.workspace_url}
                                  target="_blank"
                                  rel="noopener noreferrer"
                                >
                                  <Button
                                    type="button"
                                    variant="black"
                                    size="sm"
                                    rightIcon={<ExternalLink className="size-3" />}
                                  >
                                    Workspace
                                  </Button>
                                </a>
                              )}
                            </div>
                          </div>
                        );
                      })}
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </CardContent>
      </Card>

      {/* Panel Detail Tanggal Terpilih & Panel Tugas Tanpa Tenggat (Terpisah) */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <Card>
          <CardHeader className="bg-slate-50 flex items-center justify-between gap-2">
            <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-wider">
              <CalendarClock className="size-4 text-[#0C8C5E]" />
              <span>Detail Tanggal: {selectedDayYmd}</span>
            </CardTitle>
            <Badge variant="neutral">{selectedDayTasks.length} tugas</Badge>
          </CardHeader>
          <CardContent className="p-4 space-y-3">
            {selectedDayEvents.map((ev) => (
              <Alert key={`sel-ev-${ev.id}`} variant="success" title={`Hari-H Acara: ${ev.name}`}>
                Status: {ev.status} · Progres: {ev.progress_percentage}%
              </Alert>
            ))}

            {selectedDayTasks.length === 0 ? (
              <Text variant="muted" className="text-xs">
                Tidak ada tenggat tugas pada tanggal {selectedDayYmd}.
              </Text>
            ) : (
              <div className="space-y-2">
                {selectedDayTasks.map((t) => {
                  const sem = resolveTaskSemantic(t);
                  return (
                    <div
                      key={`sel-t-${t.id}`}
                      className={`p-3 border border-slate-200 flex items-center justify-between gap-3 ${sem.cellClass}`}
                    >
                      <div className="min-w-0">
                        <div className="text-xs font-bold truncate">
                          #{t.id} {t.name}
                        </div>
                        <div className="text-[11px] font-mono mt-0.5">
                          {sem.label} · {t.deadline_wita_time} WITA · PIC:{' '}
                          {t.pic?.name || t.pics?.[0]?.name || '-'}
                        </div>
                      </div>
                      <Button
                        type="button"
                        variant="white"
                        size="sm"
                        onClick={() => setSelectedTask(t)}
                      >
                        Buka
                      </Button>
                    </div>
                  );
                })}
              </div>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="bg-slate-50 flex items-center justify-between gap-2">
            <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-wider">
              <AlertTriangle className="size-4 text-[#F97316]" />
              <span>Tugas Tanpa Tenggat Waktu (Dipisah)</span>
            </CardTitle>
            <Badge variant="warning">{calendarData.no_deadline_count || 0} tugas</Badge>
          </CardHeader>
          <CardContent className="p-4">
            {!calendarData.no_deadline_tasks || calendarData.no_deadline_tasks.length === 0 ? (
              <Text variant="muted" className="text-xs">
                Semua tugas aktif dalam cakupan filter sudah memiliki tenggat waktu.
              </Text>
            ) : (
              <div className="space-y-2 max-h-72 overflow-y-auto pr-1">
                {calendarData.no_deadline_tasks.map((t) => {
                  const sem = resolveTaskSemantic(t);
                  return (
                    <div
                      key={`nd-${t.id}`}
                      className="p-2.5 border border-slate-200 bg-white flex items-center justify-between gap-2"
                    >
                      <div className="min-w-0">
                        <div className="text-xs font-bold text-slate-900 truncate">
                          #{t.id} {t.name}
                        </div>
                        <div className="flex items-center gap-2 mt-0.5 text-[10px] font-mono text-slate-500">
                          <Badge variant={sem.variant}>{sem.label}</Badge>
                          <span>PIC: {t.pic?.name || '-'}</span>
                        </div>
                      </div>
                      <Button
                        type="button"
                        variant="white"
                        size="sm"
                        onClick={() => setSelectedTask(t)}
                      >
                        Detail
                      </Button>
                    </div>
                  );
                })}
              </div>
            )}
          </CardContent>
        </Card>
      </div>

      {/* Modal Detail Tugas */}
      {selectedTask && (
        <TaskDetailModal
          task={selectedTask}
          onClose={() => setSelectedTask(null)}
          onTaskUpdated={() => {
            setReloadNonce((n) => n + 1);
            setSelectedTask(null);
          }}
        />
      )}
    </div>
  );
}
