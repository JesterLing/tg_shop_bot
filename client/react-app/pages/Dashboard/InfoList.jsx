import React from "react";

import { formatTimesmap } from "../../components/Utils";

const InfoList = ({ bot, nick, status, created, lastLogIn }) => {
    let statusText;
    switch(status) {
      case "noToken": 
        statusText = <span className="label accent">Токен бота не вказано</span>;
        break;
      case "noUsername": 
        statusText = <span className="label accent">Ім’я бота не вказано</span>;
        break;
      case "APIError": 
        statusText = <span className="label danger">API Telegram недоступний</span>;
        break;
      case "noWebhook": 
        statusText = <span className="label warning">Вебхук не налаштовано</span>;
        break;
      case "service": 
        statusText = <span className="label warning">Режим обслуговування</span>;
        break;
      case "DBError": 
        statusText = <span className="label danger">Помилка читання бази даних</span>;
        break;
      case "invalidToken": 
        statusText = <span className="label danger">Неправильний токен бота</span>;
        break;
      case "ok": 
        statusText = <span className="label okay">Працює</span>;
        break;
      default: 
        statusText = <span className="label warning">{status}</span>;
    }
    return(
      <div className="row">
        <div className="col-2">
          <ul>
            <li><b>Бот:</b> <a href={`https://t.me/${nick}`} target="_blank">{bot}</a></li>
            <li><b>Ім’я користувача:</b> {nick}</li>
          </ul>
        </div>
        <div className="col-2">
          <ul>
            <li><b>Статус:</b> {statusText}</li>
            <li><b>Створено:</b> { created && formatTimesmap(created) }</li>
            <li><b>Ваш останній вхід:</b> { lastLogIn && formatTimesmap(lastLogIn) }</li>
          </ul>
        </div>
      </div>
    );
  }

export default InfoList;
