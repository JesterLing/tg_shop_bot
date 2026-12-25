import React, { useState } from 'react';

import Alert from '../../components/UI/Alert';
import Input from '../../components/UI/Input';
import Radios from '../../components/UI/Radios';
import { useGetStatsQuery } from '../../service/API';
import Panels from './Panels';

const periods = [
  { value: '1', label: 'Сьогодні' },
  { value: '7', label: '7 днів' },
  { value: '30', label: '30 днів' },
  { value: 'custom', label: 'Довільний період' }
];

const presetRange = (days) => {
  const date = new Date();
  const to = date.toISOString().slice(0, 10);
  date.setUTCDate(date.getUTCDate() - (days - 1));
  return { from: date.toISOString().slice(0, 10), to };
};

const StatsTable = ({ title, headers, rows }) => (
  <div className="col-2">
    <h5>{title}</h5>
    {!rows.length ? (
      <p>За цей період даних немає.</p>
    ) : (
      <div style={{ maxHeight: '28rem', overflow: 'auto' }}>
        <table className="table table-outer-borders table-inner-borders table-striped table-condensed">
          <thead>
            <tr>
              <th scope="col">{headers[0]}</th>
              <th scope="col">{headers[1]}</th>
              <th scope="col">Виручка</th>
            </tr>
          </thead>
          <tbody>
            {rows.map(([name, count, revenue], index) => (
              <tr key={index}>
                <td>{name}</td>
                <td>{count}</td>
                <td className="nowrap">{revenue} ⭐</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    )}
  </div>
);

const Statistics = () => {
  const [period, setPeriod] = useState('1');
  const [custom, setCustom] = useState({ from: '', to: '' });
  const range = period === 'custom' ? custom : presetRange(period);
  const reversed = range.to && range.from > range.to;
  const skip = !range.from || !range.to || reversed;
  const {
    currentData: stats,
    isFetching,
    error
  } = useGetStatsQuery(range, {
    skip,
    refetchOnMountOrArgChange: true
  });

  return (
    <div>
      <h4 className="mt-20">Статистика продажів (UTC)</h4>
      <div className="form-inline">
        <Radios
          name="period"
          options={periods}
          selected={period}
          onChange={(e) => setPeriod(e.target.value)}
        />
      </div>
      {period === 'custom' && (
        <div className="row">
          <div className="col-2">
            <Input
              id="stats-from"
              label="Від"
              type="date"
              value={custom.from}
              onChange={(e) => setCustom({ ...custom, from: e.target.value })}
            />
          </div>
          <div className="col-2">
            <Input
              id="stats-to"
              label="До (включно)"
              type="date"
              value={custom.to}
              error={reversed && 'Кінцева дата не може бути раніше за початкову.'}
              onChange={(e) => setCustom({ ...custom, to: e.target.value })}
            />
          </div>
        </div>
      )}
      {!skip &&
        (isFetching ? (
          <p>Завантаження…</p>
        ) : error ? (
          <Alert type="danger" icon={true}>
            {error.data?.message || 'Не вдалося завантажити статистику.'}
          </Alert>
        ) : (
          stats && (
            <>
              <Panels
                items={[
                  { label: 'Виручка', value: `${stats.revenue} ⭐`, color: 'green' },
                  { label: 'Продажі', value: stats.sales, color: 'blue' },
                  { label: 'Повернення', value: stats.refunds, color: 'orange' },
                  { label: 'Повернено', value: `${stats.refunded_sum} ⭐`, color: 'violet' }
                ]}
              />
              <div className="row">
                <StatsTable
                  title="Топ-10 товарів"
                  headers={['Товар', 'Кількість']}
                  rows={stats.top.map(({ product, quantity, revenue }) => [
                    product,
                    quantity,
                    revenue
                  ])}
                />
                <StatsTable
                  title="Продажі за днями"
                  headers={['Дата', 'Продажі']}
                  rows={stats.days.map(({ date, sales, revenue }) => [date, sales, revenue])}
                />
              </div>
            </>
          )
        ))}
    </div>
  );
};

export default Statistics;
