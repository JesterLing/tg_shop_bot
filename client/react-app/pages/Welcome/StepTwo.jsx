import React, { useState } from 'react';
import { useNavigate } from 'react-router-dom';

import { useSetFirstStartMutation } from '../../service/API';
import { collectUserName } from '../../components/Utils';
import Checkbox from '../../components/UI/Checkbox';
import LoadingButton from '../../components/UI/LoadingButton';
import Alert from '../../components/UI/Alert';
import Button from '../../components/UI/Button';

const StepTwo = ({ users, setupCode, isFetching, prevStep }) => {
  const navigate = useNavigate();
  const [exec, { isLoading, error, data }] = useSetFirstStartMutation();
  const [selected, setSelected] = useState(null);
  const [showError, setShowError] = useState(false);
  const admins = users
    .filter((user) => (selected ? selected.includes(user.id) : Number(user.is_admin) === 1))
    .map((user) => user.id);

  const onSubmitHandler = async (event) => {
    event.preventDefault();
    if (!admins.length) {
      setShowError(true);
      return;
    }
    const { data } = await exec({ step: 2, setup_code: setupCode, admins: admins.map(Number) });
    if (data?.type === 'success' || data?.type === 'redirect') {
      navigate(data.url || '/', { replace: true });
    }
  };

  return (
    <>
      {(error || data?.type === 'error') && (
        <Alert type="danger" icon={true}>
          {error?.data?.message || data?.message || 'Не вдалося завершити налаштування.'}
        </Alert>
      )}
      <form onSubmit={onSubmitHandler}>
        <p>
          Виберіть адміністраторів магазину. Щоб з’явитися в списку, користувач має
          надіслати боту команду /start.
        </p>
        {showError && !admins.length && (
          <p className="text-red">Виберіть хоча б одного адміністратора</p>
        )}
        {isFetching && !users.length ? (
          <p>
            <span className="spinner spinning">
              <span></span>
            </span>
            &nbsp;Оновлюємо список…
          </p>
        ) : users.length ? (
          users.map((user) => (
            <Checkbox
              key={user.id}
              id={`user_${user.id}`}
              value={user.id}
              label={collectUserName(user, true)}
              checked={admins.includes(user.id)}
              onChange={(e) =>
                setSelected(
                  e.target.checked ? [...admins, user.id] : admins.filter((id) => id !== user.id)
                )
              }
            />
          ))
        ) : (
          <p>Користувачів поки немає. Список оновлюється кожні 5 секунд.</p>
        )}
        <div style={{ display: 'flex', justifyContent: 'space-between' }}>
          <Button text="Назад" color="red" hollow={true} disabled={isLoading} onClick={prevStep} />
          <LoadingButton
            text="Завершити налаштування"
            color="green"
            type="submit"
            loading={isLoading}
            disabled={isLoading}
            success={false}
          />
        </div>
      </form>
    </>
  );
};

export default StepTwo;
