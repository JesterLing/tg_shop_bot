import React from 'react';
import { useNavigate } from 'react-router-dom';
import { useForm, Controller } from 'react-hook-form';
import * as yup from 'yup';
import { yupResolver } from '@hookform/resolvers/yup';

import { useSetFirstStartMutation } from '../../service/API';
import Input from '../../components/UI/Input';
import LoadingButton from '../../components/UI/LoadingButton';
import Alert from '../../components/UI/Alert';

const StepOne = ({ setup, nextStep }) => {
  const navigate = useNavigate();
  const [exec, { isLoading, error, data }] = useSetFirstStartMutation();

  const { control, handleSubmit } = useForm({
    defaultValues: { ...setup, api_key: '' },
    mode: 'onChange',
    resolver: yupResolver(
      yup.object().shape({
        setup_code: yup.string().trim().required('Введіть код налаштування'),
        api_key: yup
          .string()
          .trim()
          .required('Введіть токен бота')
          .matches(/^[0-9]{8,10}:[a-zA-Z0-9_-]{35}$/, 'Неправильний формат токена'),
        bot_username: yup
          .string()
          .trim()
          .required('Введіть ім’я бота')
          .matches(/^[^@\s]+$/, 'Вкажіть ім’я бота без @ і пробілів')
      })
    )
  });

  const onSubmitHandler = async (values) => {
    const { data } = await exec({ ...values, step: 1 });
    if (data?.type === 'success') nextStep(values);
    if (data?.type === 'redirect') navigate(data.url || '/', { replace: true });
  };

  return (
    <>
      {(error || data?.type === 'error') && (
        <Alert type="danger" icon={true}>
          {error?.data?.message || data?.message || 'Не вдалося налаштувати бота.'}
        </Alert>
      )}
      <form onSubmit={handleSubmit(onSubmitHandler)}>
        <Controller
          name="setup_code"
          control={control}
          render={({ field, fieldState: { error } }) => (
            <Input
              id="setup_code"
              label="Код налаштування"
              type="password"
              autoComplete="off"
              error={error?.message}
              {...field}
            />
          )}
        />
        <Controller
          name="bot_username"
          control={control}
          render={({ field: { value, ...rest }, fieldState: { error } }) => (
            <Input
              id="bot_username"
              label="Ім’я Telegram-бота"
              addon="@"
              value={value || ''}
              error={error?.message}
              {...rest}
            />
          )}
        />
        <Controller
          name="api_key"
          control={control}
          render={({ field: { value, ...rest }, fieldState: { error } }) => (
            <Input
              id="api_key"
              label="Токен Telegram-бота"
              type="password"
              autoComplete="new-password"
              caption={
                <a
                  href="https://core.telegram.org/bots/features#creating-a-new-bot"
                  target="_blank"
                  rel="noreferrer">
                  Як отримати токен
                </a>
              }
              value={value || ''}
              error={error?.message}
              {...rest}
            />
          )}
        />
        <div style={{ display: 'flex', justifyContent: 'end' }}>
          <LoadingButton
            text="Далі"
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

export default StepOne;
