import React, { useState } from 'react';
import { Navigate } from 'react-router-dom';

import { useFirstStartQuery } from '../../service/API';
import Alert from '../../components/UI/Alert';

import useTitle from '../../hooks/useTitle';
import StepOne from './StepOne';
import StepTwo from './StepTwo';

import './Welcome.less';

const Welcome = () => {
  useTitle('Початкове налаштування бота');
  const [step, setStep] = useState(1);
  const [setup, setSetup] = useState({ setup_code: '', bot_username: '' });
  const { currentData, isFetching, error } = useFirstStartQuery(
    { step, setup_code: setup.setup_code },
    { skip: step === 1, pollingInterval: 5000 }
  );

  const nextStep = ({ setup_code, bot_username }) => {
    setSetup({ setup_code, bot_username });
    setStep(2);
  };

  if (currentData?.type === 'redirect') {
    return <Navigate to={currentData.url || '/'} replace />;
  }

  return (
    <div className="container welcome-container">
      <div className="welcome-center">
        <h2>Налаштуймо вашого бота</h2>
        {error && (
          <Alert type="danger" icon={true}>
            {error.data?.message || 'Не вдалося завантажити список користувачів.'}
          </Alert>
        )}
        <ul className="form-stepper">
          {['Дані бота', 'Адміністратори'].map((label, i) => (
            <li className={`${step > i + 1 ? 'finish' : step == i + 1 ? 'active' : ''}`} key={i}>
              <span className="form-stepper-circle">
                <span>{i + 1}</span>
              </span>
              <div className="label">{label}</div>
            </li>
          ))}
        </ul>
        {step === 1 ? (
          <StepOne setup={setup} nextStep={nextStep} />
        ) : (
          <StepTwo
            users={currentData?.data?.users || []}
            setupCode={setup.setup_code}
            isFetching={isFetching}
            prevStep={() => setStep(1)}
          />
        )}
      </div>
    </div>
  );
};

export default Welcome;
