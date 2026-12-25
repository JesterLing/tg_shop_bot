import React, { useEffect, useMemo } from 'react';

import DataTable from '../../components/DataTable/DataTable';
import Alert from '../../components/UI/Alert';
import LoadingButton from '../../components/UI/LoadingButton';
import { formatTimesmap } from '../../components/Utils';
import { useCancelMailingMutation, useGetMailingsQuery } from '../../service/API';

const isActive = ({ status }) => status === 'queued' || status === 'running';
const getRowId = (row) => row.id;

const Status = ({ value }) => {
  switch (value) {
    case 'queued':
      return <span className="label accent">У черзі</span>;
    case 'running':
      return <span className="label accent">Надсилається</span>;
    case 'done':
      return <span className="label okay">Завершено</span>;
    case 'cancelled':
      return <span className="label warning">Скасовано</span>;
    default:
      return <span className="label">Невідомо</span>;
  }
};

const MailingList = () => {
  const { data, isLoading, error, refetch } = useGetMailingsQuery(undefined, {
    refetchOnMountOrArgChange: true
  });
  const [cancel, { isLoading: cancelling, originalArgs, error: cancelError }] =
    useCancelMailingMutation();
  const active = data?.some(isActive);

  useEffect(() => {
    if (!active) return;
    const timer = setInterval(refetch, 3000);
    return () => clearInterval(timer);
  }, [active, refetch]);

  const columns = useMemo(
    () => [
      { Header: '#ID', accessor: 'id' },
      {
        Header: 'Створено',
        accessor: 'created_at',
        Cell: ({ value }) => (value == null ? '—' : formatTimesmap(value))
      },
      {
        Header: 'Повідомлення',
        accessor: 'text',
        Cell: ({ value }) => (
          <div style={{ overflowWrap: 'anywhere', maxHeight: '6rem', overflow: 'auto' }}>
            {value}
          </div>
        )
      },
      {
        Header: 'Статус',
        accessor: 'status',
        Cell: ({ value, row: { original: item } }) => (
          <>
            <Status value={value} />
            {item.error && <div>{item.error}</div>}
          </>
        )
      },
      {
        Header: 'Прогрес',
        id: 'progress',
        Cell: ({ row: { original: item } }) => (
          <>
            <div>
              Надіслано {item.sent} із {item.total}
            </div>
            <div>Помилок {item.failed}</div>
            <div>Заблокували бота {item.blocked}</div>
          </>
        )
      },
      {
        Header: 'Дія',
        id: 'cancel',
        Cell: ({ row: { original: item } }) =>
          isActive(item) && (
            <LoadingButton
              text="Скасувати"
              color="red"
              compact={true}
              hollow={true}
              disabled={cancelling}
              loading={cancelling && originalArgs === item.id}
              onClick={() => cancel(item.id)}
            />
          )
      }
    ],
    [cancel, cancelling, originalArgs]
  );

  return (
    <div>
      <h5>Історія розсилок</h5>
      {cancelError && (
        <Alert type="danger" icon={true}>
          {cancelError.data?.message || 'Не вдалося скасувати розсилку.'}
        </Alert>
      )}
      {error && (
        <Alert type="danger" icon={true}>
          {error.data?.message || 'Не вдалося завантажити розсилки.'}
        </Alert>
      )}
      {isLoading && <p>Завантаження…</p>}
      {data &&
        (data.length ? (
          <div style={{ overflowX: 'auto' }}>
            <DataTable
              columns={columns}
              data={data}
              getRowId={getRowId}
              group={() => {}}
              preserveState={true}
            />
          </div>
        ) : (
          <p>Розсилок поки немає.</p>
        ))}
    </div>
  );
};

export default MailingList;
