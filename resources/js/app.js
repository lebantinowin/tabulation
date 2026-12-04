import './bootstrap';
import { setupJudgeScoring } from './judge-scoring';

const scoring = document.getElementById('judge-scoring');
if (scoring) setupJudgeScoring(scoring);
