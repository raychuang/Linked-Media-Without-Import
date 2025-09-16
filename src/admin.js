import ReactDOM from 'react-dom';
import BulkForm from './components/BulkForm';
import './admin.css';

const adminAppContainer = document.getElementById('lmwi-admin-app');
if (adminAppContainer) {
    ReactDOM.render(<BulkForm />, adminAppContainer);
}